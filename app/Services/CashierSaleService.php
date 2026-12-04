<?php

namespace App\Services;

use App\Models\Outlet;
use App\Models\OutletPrice;
use App\Models\OwnerStock;
use App\Models\PaymentMethod;
use App\Models\Penjualan;
use App\Models\PenjualanDraft;
use App\Models\PenjualanItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Transaction;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Support\InvoiceNumber;
use App\Support\Qty;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CashierSaleService
{
    /** Semua penjualan kasir memakai metode pembayaran default ini (payment_methods.id = 1). */
    public const DEFAULT_PAYMENT_METHOD_ID = 1;

    public function __construct(
        private readonly PriceCalculator $calculator,
        private readonly OutletStockService $stockService,
        private readonly PromotionService $promotionService
    ) {}

    public function checkout(Authenticatable $user, array $data): Penjualan
    {
        $outletId = (int) $data['outlet_id'];
        $cart = $user->cart()
            ->wherePivot('outlet_id', (string) $outletId)
            ->withPivot('qty', 'serial_number', 'stock_id', 'owner_stock_id', 'outlet_id')
            ->get();

        return $this->process($user, $data, $this->normalizeCart($cart), $outletId, true);
    }

    /**
     * Draft penjualan -> invoice sungguhan (stok berkurang, nomor invoice dibuat, transaksi tercatat).
     * Draft dikunci baris demi baris: klik ganda / dua perangkat tidak membuat invoice dua kali.
     * Harga, promo, dan HPP dihitung ulang saat ini (sama seperti checkout biasa).
     */
    public function checkoutDraft(PenjualanDraft $draft, Authenticatable $user): Penjualan
    {
        return DB::transaction(function () use ($draft, $user) {
            $locked = PenjualanDraft::whereKey($draft->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new RuntimeException('Draft tidak ditemukan.');
            }
            if ($locked->status !== PenjualanDraft::STATUS_DRAFT) {
                throw new RuntimeException('Draft ini sudah diproses menjadi invoice.');
            }

            $outletId = (int) $locked->outlet_id;
            $order = $this->process($user, [
                'outlet_id' => $outletId,
                'customer_id' => $locked->customer_id,
                'voucher_codes' => $locked->voucher_codes ?? [],
            ], $this->cartFromDraft($locked), $outletId, false);

            $locked->update([
                'status' => PenjualanDraft::STATUS_PROCESSED,
                'penjualan_id' => $order->id,
                'processed_by' => $user->getAuthIdentifier(),
                'processed_at' => now(),
            ]);

            return $order;
        });
    }

    /**
     * Pratinjau invoice dari draft: memakai perhitungan yang sama dengan checkout, tetapi
     * TIDAK menulis apa pun (tanpa lock, tanpa nomor invoice, tanpa mengurangi stok).
     * Mengembalikan Penjualan yang belum disimpan, siap dirender oleh view nota.
     */
    public function previewDraft(PenjualanDraft $draft): Penjualan
    {
        $outletId = (int) $draft->outlet_id;
        $calc = $this->calculate(['voucher_codes' => $draft->voucher_codes ?? []], $this->cartFromDraft($draft), $outletId, false);

        $items = collect();
        foreach ($calc['allocations'] as $allocation) {
            $item = new PenjualanItem($this->itemAttributes($allocation));
            $item->setRelation('product', $allocation['product']);
            $items->push($item);
        }

        $sale = new Penjualan([
            'customer_id' => $draft->customer_id,
            'outlet_id' => $outletId,
            'kasir_id' => $draft->created_by,
            'discount' => $calc['discountTotal'],
            'total' => $calc['grandTotal'],
            'subtotal' => $calc['subtotal'],
            'discount_total' => $calc['discountTotal'],
            'promotion_total' => $calc['promotionTotal'],
            'voucher_total' => $calc['voucherTotal'],
            'grand_total' => $calc['grandTotal'],
            'status' => 'draft',
        ]);
        $sale->created_at = now();
        $sale->setRelation('items', $items);
        $sale->setRelation('outlet', $draft->outlet);
        $sale->setRelation('customer', $draft->customer ?? new User(['name' => 'Umum']));

        return $sale;
    }

    /** Daftar produk (dengan pivot->qty) dari isi draft, bentuknya sama dengan keranjang kasir. */
    private function cartFromDraft(PenjualanDraft $draft): Collection
    {
        $rows = $draft->items()->get();
        $products = Product::whereIn('id', $rows->pluck('product_id'))->get()->keyBy('id');

        $cart = $rows->map(function ($row) use ($products) {
            $product = $products->get($row->product_id);
            if (! $product) {
                throw new RuntimeException('Ada produk di draft yang sudah tidak tersedia. Edit draft lalu hapus produk tersebut.');
            }
            $product = clone $product;
            $product->setRelation('pivot', (object) ['qty' => (float) $row->qty]);

            return $product;
        });

        return $this->normalizeCart($cart);
    }

    /**
     * Pengaman terakhir: bila (karena data lama / race) satu produk ada di >1 baris keranjang,
     * gabungkan menjadi satu baris per produk supaya nota tidak menampilkan produk ganda.
     */
    private function normalizeCart(Collection $cart): Collection
    {
        return $cart->groupBy('id')->map(function ($rows) {
            $first = $rows->first();
            $first->pivot->qty = Qty::normalize($rows->sum(fn ($row) => (float) $row->pivot->qty));

            return $first;
        })->values();
    }

    private function process(Authenticatable $user, array $data, Collection $cart, int $outletId, bool $detachCart): Penjualan
    {
        if ($cart->isEmpty()) {
            throw new RuntimeException('Keranjang masih kosong.');
        }

        return DB::transaction(function () use ($user, $data, $cart, $outletId, $detachCart) {
            // Tanpa buka/tutup kasir & shift: penjualan langsung dicatat (sesi/shift = null).

            $calc = $this->calculate($data, $cart, $outletId, true);
            $allocations = $calc['allocations'];
            $discountTotal = $calc['discountTotal'];
            $subtotal = $calc['subtotal'];
            $promotionTotal = $calc['promotionTotal'];
            $promotionResult = $calc['promotionResult'];
            $vouchers = $calc['vouchers'];
            $voucherAmounts = $calc['voucherAmounts'];
            $voucherTotal = $calc['voucherTotal'];
            $grandTotal = $calc['grandTotal'];

            // Tanpa input uang diterima/kembalian: dianggap dibayar pas sebesar total (transfer).
            $paidAmount = (float) $grandTotal;

            // Metode pembayaran selalu default (id 1); input dari client diabaikan.
            $paymentMethod = PaymentMethod::find(self::DEFAULT_PAYMENT_METHOD_ID);

            // Nomor invoice dibuat sekali di sini (counter per outlet, dikunci di transaksi ini),
            // disimpan, lalu dibaca semua layar. Kolom `code` lama tidak diisi lagi (nullable).
            $customerId = filled($data['customer_id'] ?? null)
                ? $data['customer_id']
                : \App\Models\User::defaultCustomer()->id;
            $invoiceNumber = InvoiceNumber::generate(
                Outlet::findOrFail($outletId),
                \App\Models\User::find($customerId),
                now()
            );

            $order = Penjualan::create([
                'invoice_number' => $invoiceNumber,
                'customer_id' => $customerId,
                'outlet_id' => $outletId,
                'kasir_id' => $user->getAuthIdentifier(),
                'cashier_session_id' => null,
                'cashier_shift_id' => null,
                'voucher_id' => $vouchers->first()?->id,
                'salesman_id' => $data['salesman_id'] ?? null,
                'discount' => $discountTotal,
                'total' => $grandTotal,
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'promotion_total' => $promotionTotal,
                'voucher_total' => $voucherTotal,
                'grand_total' => $grandTotal,
                'paid_amount' => $paidAmount,
                'change_amount' => $paidAmount - $grandTotal,
                'payment_method_id' => $paymentMethod?->id,
                'payment_method_name' => $paymentMethod?->name ?? 'Tunai',
                'payment_reference' => null,
                'status' => 'paid',
            ]);

            foreach ($allocations as $allocation) {
                $product = $allocation['product'];
                $ownerStock = $allocation['ownerStock'];
                $qty = $allocation['qty'];
                $price = $allocation['price'];

                $order->items()->create($this->itemAttributes($allocation));

                $this->stockService->issue(
                    $ownerStock,
                    $qty,
                    Penjualan::class,
                    $order->id,
                    $user,
                    "Penjualan {$order->nomor_tampil} - {$product->name}"
                );
            }

            foreach ($promotionResult['applications'] as $application) {
                $order->promotionApplications()->create($application);
            }

            foreach ($vouchers as $voucher) {
                VoucherRedemption::create([
                    'voucher_id' => $voucher->id,
                    'penjualan_id' => $order->id,
                    'outlet_id' => $outletId,
                    'cashier_id' => $user->getAuthIdentifier(),
                    'code' => $voucher->code,
                    'type' => $voucher->type,
                    'value' => $voucher->value,
                    'amount' => $voucherAmounts[$voucher->id] ?? 0,
                ]);
            }

            if ($paymentMethod) {
                Transaction::create([
                    'penjualan_id' => $order->id,
                    'payment_method' => $paymentMethod->id,
                    'tanggal' => now(),
                    'status' => 'paid',
                ]);
            }

            if ($detachCart) {
                $user->cart()->wherePivot('outlet_id', (string) $outletId)->detach();
            }

            return $order->load(['items.product', 'cashierShift', 'vouchers', 'promotionApplications.promotion', 'paymentMethod']);
        });
    }

    /**
     * Hitung alokasi stok (FIFO per batch), harga, promo, dan voucher. Dipakai checkout sungguhan
     * ($lock = true, di dalam transaksi) dan pratinjau draft ($lock = false, hanya membaca).
     */
    private function calculate(array $data, Collection $cart, int $outletId, bool $lock): array
    {
        $rules = OutletPrice::with('outlet')->where('outlet_id', $outletId)
            ->currentlyActive()
            ->get()
            ->keyBy('product_id');
        $allocations = [];
        $subtotal = 0;
        $discountTotal = 0;

        foreach ($cart as $product) {
            // Qty desimal hanya untuk produk yang ditandai qty_desimal; produk lain harus bulat.
            $requestedQty = Qty::normalize((float) $product->pivot->qty);
            if (! $product->allowsDecimalQty()) {
                if (! Qty::isWhole($requestedQty)) {
                    throw new RuntimeException("Qty {$product->name} harus bilangan bulat (produk ini tidak boleh qty desimal).");
                }
                $requestedQty = (float) max(1, round($requestedQty));
            } elseif (Qty::lte($requestedQty, 0)) {
                $requestedQty = 0.001;
            }
            $stocks = $this->lockedStocksForCartItem($product, $outletId, $lock);
            $remaining = $requestedQty;
            // Harga jual memakai HPP terbaru untuk semua batch; stok tetap berkurang per batch (FIFO).
            $latestHpp = app(\App\Services\LatestHpp::class)->forProduct((int) $outletId, (int) $product->id);

            foreach ($stocks as $ownerStock) {
                if (Qty::lte($remaining, 0)) {
                    break;
                }

                $qty = Qty::normalize(min($remaining, (float) $ownerStock->qty));
                if (Qty::lte($qty, 0)) {
                    continue;
                }

                $price = $this->calculator->calculateItem(
                    $latestHpp,
                    $rules->get($product->id),
                    $product
                );
                $lineTotal = Qty::money($qty, $price['price']);
                $allocations[] = compact('product', 'ownerStock', 'qty', 'price') + [
                    'line_total' => $lineTotal,
                    'remaining_total' => $lineTotal,
                ];
                $subtotal += $lineTotal;
                $discountTotal += Qty::money($qty, $price['disc_toko_amount']);
                $remaining = Qty::normalize($remaining - $qty);
            }

            if (! Qty::lte($remaining, 0)) {
                throw new RuntimeException("Stok outlet untuk {$product->name} tidak mencukupi.");
            }
        }

        // Active promotions are evaluated automatically. PromotionService
        // skips the ones whose item or minimum-purchase conditions are not
        // met, so they never block an otherwise valid checkout.
        $promotions = $this->promotionService->activeForOutlet($outletId, now(), true);

        $promotionResult = $this->promotionService->apply($allocations, $promotions, true);
        $allocations = $promotionResult['allocations'];
        $subtotal = (int) $promotionResult['subtotal'];
        $promotionTotal = (int) $promotionResult['promotion_total'];

        $vouchers = $this->lockedVouchers($data['voucher_codes'] ?? [], $outletId, $lock);
        $voucherAmounts = [];
        $lineBalances = collect($allocations)->mapWithKeys(fn ($allocation, $index) => [
            $index => $allocation['line_total'],
        ])->all();
        foreach ($vouchers as $voucher) {
            $eligibleIndexes = collect($allocations)
                ->keys()
                ->filter(fn ($index) => $voucher->appliesToProduct((int) $allocations[$index]['product']->id))
                ->filter(fn ($index) => $lineBalances[$index] > 0)
                ->values()
                ->all();
            $voucherBase = array_sum(array_intersect_key($lineBalances, array_flip($eligibleIndexes)));
            $amount = (int) $this->calculator->voucherAmount($voucher, $voucherBase);
            if (empty($eligibleIndexes)) {
                throw new RuntimeException("Voucher {$voucher->code} tidak berlaku untuk item transaksi.");
            }
            if ($amount <= 0 && (float) ($voucher->min_purchase ?? 0) > $voucherBase) {
                throw new RuntimeException("Minimum pembelian voucher {$voucher->code} belum terpenuhi.");
            }
            $voucherAmounts[$voucher->id] = $amount;
            $this->reduceVoucherFromLines($lineBalances, $eligibleIndexes, $amount, $voucherBase);
        }

        $voucherTotal = array_sum($voucherAmounts);
        $grandTotal = max(0, $subtotal - $voucherTotal);

        return compact(
            'allocations', 'subtotal', 'discountTotal', 'promotionResult', 'promotionTotal',
            'vouchers', 'voucherAmounts', 'voucherTotal', 'grandTotal'
        );
    }

    /** Atribut baris invoice dari satu alokasi (dipakai penyimpanan nyata dan pratinjau). */
    private function itemAttributes(array $allocation): array
    {
        $product = $allocation['product'];
        $ownerStock = $allocation['ownerStock'];
        $qty = $allocation['qty'];
        $price = $allocation['price'];

        return [
            ...$price,
            // Snapshot HPP = biaya asli batch yang terjual (bukan HPP terbaru
            // yang dipakai menghitung harga), supaya laba penjualan terbaca benar.
            'hpp' => (float) ($ownerStock->hpp ?? $product->harga_beli ?? $price['hpp']),
            'product_id' => $product->id,
            'stock_id' => $ownerStock->stock_id,
            'owner_stock_id' => $ownerStock->id,
            'qty' => $qty,
            'price' => $this->calculator->money($allocation['line_total'] / max(Qty::EPSILON, $qty)),
            'subtotal' => $allocation['line_total'],
            'base_price' => $this->calculator->money($allocation['base_line_total'] / max(Qty::EPSILON, $qty)),
            'base_subtotal' => $allocation['base_line_total'],
            'promotion_discount' => $allocation['promotion_discount'],
            'promotion_details' => $allocation['promotion_details'],
            'serial_number' => null,
        ];
    }

    private function lockedStocksForCartItem($product, int $outletId, bool $lock = true)
    {
        $query = OwnerStock::with('stock')
            ->where('owner_id', $outletId)
            ->where('product_id', $product->id)
            ->where('qty', '>', 0)
            ->where(function ($query) {
                $query->whereNull('expired_at')->orWhereDate('expired_at', '>=', today());
            });

        $query->orderBy('created_at')->orderBy('id');

        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    private function lockedVouchers(array $codes, int $outletId, bool $lock = true)
    {
        $codes = collect($codes)
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->values();

        if ($codes->isEmpty()) {
            return collect();
        }

        $vouchers = Voucher::with(['products', 'outlets'])
            ->whereIn('code', $codes)
            ->where(function ($query) use ($outletId) {
                $query->where(function ($legacy) use ($outletId) {
                    $legacy->whereNull('outlet_id')->orWhere('outlet_id', $outletId);
                })->whereDoesntHave('outlets')
                    ->orWhereHas('outlets', fn ($outlets) => $outlets->whereKey($outletId));
            })
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()
            ->keyBy('code');
        if ($vouchers->count() !== $codes->count()) {
            throw new RuntimeException('Satu atau lebih kode voucher tidak ditemukan.');
        }

        $ordered = collect();
        foreach ($codes as $code) {
            $voucher = $vouchers->get($code);
            if (! $voucher->isActive()) {
                throw new RuntimeException("Voucher {$code} sudah tidak aktif atau sudah digunakan.");
            }
            if ($voucher->redemptions()->exists()) {
                throw new RuntimeException("Voucher {$code} sudah digunakan.");
            }
            $ordered->push($voucher);
        }

        return $ordered;
    }

    private function reduceVoucherFromLines(array &$lineBalances, array $eligibleIndexes, int $amount, int $base): void
    {
        if ($amount <= 0 || $base <= 0) {
            return;
        }

        $remaining = $amount;
        foreach ($eligibleIndexes as $position => $index) {
            $available = (int) $lineBalances[$index];
            $reduction = $position === count($eligibleIndexes) - 1
                ? min($available, $remaining)
                : min($available, (int) round($amount * $available / $base, 0, PHP_ROUND_HALF_UP));
            $lineBalances[$index] -= $reduction;
            $remaining -= $reduction;
            if ($remaining <= 0) {
                break;
            }
        }
    }
}