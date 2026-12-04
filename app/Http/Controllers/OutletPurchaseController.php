<?php

namespace App\Http\Controllers;

use App\Models\OutletPurchase;
use App\Models\OwnerStock;
use App\Services\LatestHpp;
use App\Models\OutletPurchaseItem;
use App\Models\Product;
use App\Services\OutletStockService;
use App\Models\Supplier;
use App\Support\OutletAccess;
use App\Support\Qty;
use App\Support\IndonesianNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Belanja langsung toko.
 *
 * Alur: SIMPAN (status DRAFT, stok BELUM bertambah) -> boleh diedit / ditambah barang / dihapus
 *       -> KONFIRMASI "Simpan & Tambah Stok" (status RECEIVED, stok & kartu stok bertambah).
 * Draft hanya boleh dikelola pembuatnya (atau owner / superadmin).
 */
class OutletPurchaseController extends Controller
{
    public function index(Request $request)
    {
        $this->ensurePurchaseAccess();
        $outletId = OutletAccess::id($request, false);
        $status = $request->input('status');
        $status = in_array($status, [OutletPurchase::STATUS_DRAFT, OutletPurchase::STATUS_RECEIVED], true) ? $status : null;

        $purchases = OutletPurchase::with(['outlet', 'supplier', 'items', 'creator'])
            ->when($outletId, fn ($query) => $query->where('outlet_id', $outletId))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest('purchase_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $draftCount = OutletPurchase::draft()
            ->when($outletId, fn ($query) => $query->where('outlet_id', $outletId))
            ->count();

        return view('outlet-purchases.index', compact('purchases', 'status', 'draftCount'));
    }

    public function create(Request $request)
    {
        $this->ensurePurchaseAccess();

        return view('outlet-purchases.form', [
            'purchase' => null,
            'outlets' => OutletAccess::outlets(),
            'selectedOutletId' => OutletAccess::id($request, false),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'products' => Product::orderBy('name')->get(['id', 'code', 'name', 'satuan']),
        ]);
    }

    /**
     * HPP terbaru untuk produk milik supplier (isi otomatis harga beli di form).
     * Outlet dipilih -> HPP batch terbaru outlet itu; outlet belum punya batch produk tsb
     * (atau outlet belum dipilih) -> HPP batch terbaru semua outlet -> products.harga_beli.
     * Mengembalikan {product_id: hpp}. Draft belum punya batch, jadi tidak memengaruhi HPP terbaru.
     */
    public function latestHpp(Request $request, LatestHpp $latestHpp)
    {
        $this->ensurePurchaseAccess();

        $outletId = OutletAccess::id($request, false);
        $productIds = Product::query()
            ->when($request->filled('supplier_id'), fn ($q) => $q->whereHas('suppliers', fn ($s) => $s->where('suppliers.id', $request->integer('supplier_id'))))
            ->pluck('id');

        $global = $latestHpp->forProductsAllOutlets($productIds);

        if ($outletId) {
            $outletHpp = $latestHpp->forProducts($outletId, $productIds);
            $hasBatch = OwnerStock::where('owner_id', $outletId)
                ->whereIn('product_id', $productIds)
                ->distinct()
                ->pluck('product_id')
                ->flip();

            foreach ($productIds as $id) {
                $global[$id] = $hasBatch->has($id) ? ($outletHpp[$id] ?? $global[$id] ?? 0) : ($global[$id] ?? 0);
            }
        }

        return response()->json($global);
    }

    /** Simpan sebagai DRAFT. Stok toko BELUM bertambah. */
    public function store(Request $request)
    {
        $this->ensurePurchaseAccess();
        $this->normalizeInput($request);
        $this->validateInput($request);
        $outletId = OutletAccess::id($request);
        $this->validateQtyRules($request);

        $purchase = DB::transaction(function () use ($request, $outletId) {
            $purchase = OutletPurchase::create([
                'code' => $this->newCode(),
                'outlet_id' => $outletId,
                'supplier_id' => $request->supplier_id,
                'created_by' => auth()->id(),
                'purchase_date' => $request->purchase_date,
                'invoice_number' => $request->invoice_number,
                'paid_amount' => $request->input('paid_amount', 0),
                'payment_method' => $request->payment_method,
                'status' => OutletPurchase::STATUS_DRAFT,
                'notes' => $request->notes,
            ]);

            $this->syncItems($purchase, $request->items);

            return $purchase;
        });

        return redirect()->route('outlet-purchases.show', $purchase)->with(
            'toast_success',
            'Draft belanja langsung tersimpan. Stok toko BELUM bertambah. Periksa dulu, lalu klik "Simpan & Tambah Stok".'
        );
    }

    public function show(OutletPurchase $outletPurchase)
    {
        $this->ensurePurchaseAccess();
        $this->authorizeOutlet($outletPurchase);

        return view('outlet-purchases.show', [
            'purchase' => $outletPurchase->load(['outlet', 'supplier', 'creator', 'confirmer', 'items.product']),
            'canManage' => $outletPurchase->isDraft() && $this->canManageDraft($outletPurchase),
        ]);
    }

    /** Edit draft (tambah/ubah/hapus barang). */
    public function edit(OutletPurchase $outletPurchase)
    {
        $this->ensurePurchaseAccess();
        $this->authorizeOutlet($outletPurchase);

        if (! $outletPurchase->isDraft()) {
            return redirect()->route('outlet-purchases.show', $outletPurchase)
                ->with('toast_error', 'Pembelian ini sudah disimpan ke stok dan tidak bisa diedit.');
        }
        $this->authorizeDraftOwner($outletPurchase);

        $outletPurchase->load('items.product');

        return view('outlet-purchases.form', [
            'purchase' => $outletPurchase,
            'outlets' => OutletAccess::outlets(),
            'selectedOutletId' => $outletPurchase->outlet_id,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'initialItems' => $outletPurchase->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'label' => trim(($item->product?->code ?? '').' — '.($item->product?->name ?? 'Produk')),
                'qty_desimal' => (bool) $item->product?->allowsDecimalQty(),
                'qty' => Qty::normalize($item->qty),
                'harga_beli' => (float) $item->harga_beli,
                'batch_number' => $item->batch_number,
                'expired_at' => $item->expired_at?->toDateString(),
            ])->values(),
        ]);
    }

    /** Simpan perubahan draft. Stok tetap belum bertambah. */
    public function update(Request $request, OutletPurchase $outletPurchase)
    {
        $this->ensurePurchaseAccess();
        $this->authorizeOutlet($outletPurchase);

        if (! $outletPurchase->isDraft()) {
            return redirect()->route('outlet-purchases.show', $outletPurchase)
                ->with('toast_error', 'Pembelian ini sudah disimpan ke stok dan tidak bisa diedit.');
        }
        $this->authorizeDraftOwner($outletPurchase);

        $this->normalizeInput($request);
        $this->validateInput($request);
        $outletId = OutletAccess::id($request);
        $this->validateQtyRules($request);

        try {
            DB::transaction(function () use ($request, $outletId, $outletPurchase) {
                // Kunci baris: bila bersamaan sudah dikonfirmasi, perubahan ini ditolak.
                $purchase = OutletPurchase::whereKey($outletPurchase->id)->lockForUpdate()->firstOrFail();
                if (! $purchase->isDraft()) {
                    throw new RuntimeException('Pembelian ini baru saja disimpan ke stok sehingga tidak bisa diedit lagi.');
                }

                $purchase->update([
                    'outlet_id' => $outletId,
                    'supplier_id' => $request->supplier_id,
                    'purchase_date' => $request->purchase_date,
                    'invoice_number' => $request->invoice_number,
                    'paid_amount' => $request->input('paid_amount', 0),
                    'payment_method' => $request->payment_method,
                    'notes' => $request->notes,
                ]);

                $this->syncItems($purchase, $request->items);
            });
        } catch (RuntimeException $e) {
            return redirect()->route('outlet-purchases.show', $outletPurchase)->with('toast_error', $e->getMessage());
        }

        return redirect()->route('outlet-purchases.show', $outletPurchase)->with(
            'toast_success',
            'Draft diperbarui. Stok toko belum bertambah sampai Anda klik "Simpan & Tambah Stok".'
        );
    }

    /**
     * KONFIRMASI: status draft -> received dan stok toko + kartu stok bertambah.
     * Dikunci per baris sehingga klik ganda / dua perangkat tidak menambah stok dua kali.
     */
    public function confirm(OutletPurchase $outletPurchase, OutletStockService $stockService)
    {
        $this->ensurePurchaseAccess();
        $this->authorizeOutlet($outletPurchase);
        $this->authorizeDraftOwner($outletPurchase);

        try {
            $result = DB::transaction(function () use ($outletPurchase, $stockService) {
                $purchase = OutletPurchase::whereKey($outletPurchase->id)->lockForUpdate()->firstOrFail();
                if (! $purchase->isDraft()) {
                    return 'already';
                }

                $items = $purchase->items()->orderBy('id')->get();
                if ($items->isEmpty()) {
                    throw new RuntimeException('Draft belum memiliki barang. Tambahkan barang lewat Edit.');
                }

                foreach ($items as $index => $item) {
                    $batch = $item->batch_number ?: $purchase->code.'-'.($index + 1);

                    $ownerStock = $stockService->receive(
                        $purchase->outlet_id,
                        $item->product_id,
                        (float) $item->qty,
                        (float) $item->harga_beli,
                        [
                            'expired_at' => $item->expired_at,
                            'batch_number' => $batch,
                            'source_type' => OutletPurchase::class,
                            'source_id' => $purchase->id,
                            'notes' => "Pembelian langsung outlet {$purchase->code} dari supplier",
                        ],
                        OutletPurchase::class,
                        $purchase->id,
                        auth()->user()
                    );

                    $item->update(['owner_stock_id' => $ownerStock->id, 'batch_number' => $batch]);
                }

                $purchase->update([
                    'status' => OutletPurchase::STATUS_RECEIVED,
                    'confirmed_at' => now(),
                    'confirmed_by' => auth()->id(),
                ]);

                return 'confirmed';
            });
        } catch (RuntimeException $e) {
            // Transaksi di-rollback penuh: tidak ada stok yang setengah masuk. Draft tetap utuh.
            return redirect()->route('outlet-purchases.show', $outletPurchase)
                ->with('toast_error', 'Stok belum bertambah. '.$e->getMessage());
        }

        if ($result === 'already') {
            return redirect()->route('outlet-purchases.show', $outletPurchase)
                ->with('toast_success', 'Pembelian ini sudah disimpan ke stok sebelumnya (tidak ditambahkan dua kali).');
        }

        return redirect()->route('outlet-purchases.show', $outletPurchase)
            ->with('toast_success', 'Pembelian disimpan dan stok toko berhasil bertambah.');
    }

    /** Hapus DRAFT (belum menyentuh stok). Pembelian yang sudah masuk stok tidak bisa dihapus dari sini. */
    public function destroy(OutletPurchase $outletPurchase)
    {
        $this->ensurePurchaseAccess();
        $this->authorizeOutlet($outletPurchase);

        if (! $outletPurchase->isDraft()) {
            return redirect()->route('outlet-purchases.show', $outletPurchase)
                ->with('toast_error', 'Pembelian yang sudah masuk stok tidak bisa dihapus. Hanya draft yang bisa dihapus.');
        }
        $this->authorizeDraftOwner($outletPurchase);

        $outletPurchase->delete();

        return redirect()->route('outlet-purchases.index')->with('toast_success', 'Draft belanja langsung dihapus.');
    }

    // ------------------------------------------------------------------

    /** Qty boleh koma ("1,25") dan harga boleh format Indonesia; dinormalkan sebelum validasi. */
    private function normalizeInput(Request $request): void
    {
        $request->merge([
            'paid_amount' => IndonesianNumber::parse($request->input('paid_amount')),
            'items' => collect($request->input('items', []))->map(function ($item) {
                $item['harga_beli'] = IndonesianNumber::parse($item['harga_beli'] ?? null);
                if (array_key_exists('qty', $item)) {
                    $item['qty'] = Qty::parse($item['qty']) ?? $item['qty'];
                }

                return $item;
            })->all(),
        ]);
    }

    private function validateInput(Request $request): void
    {
        $request->validate([
            'outlet_id' => 'required|integer|exists:outlets,id',
            'supplier_id' => 'required|integer|exists:suppliers,id',
            'purchase_date' => 'required|date',
            'invoice_number' => 'nullable|string|max:100',
            'paid_amount' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.qty' => 'required|numeric|min:0.001',
            'items.*.harga_beli' => 'required|numeric|min:0',
            'items.*.batch_number' => 'nullable|string|max:100',
            'items.*.expired_at' => 'nullable|date',
        ]);
    }

    /** Produk non-desimal harus bulat; produk desimal maksimal 3 angka di belakang koma. */
    private function validateQtyRules(Request $request): void
    {
        $productsById = Product::whereIn('id', collect($request->items)->pluck('product_id')->unique()->values())
            ->get()->keyBy('id');

        foreach ($request->items as $index => $item) {
            $product = $productsById->get((int) $item['product_id']);
            $qtyRule = Qty::rule((bool) $product?->allowsDecimalQty(), 'Qty '.($product?->name ?? 'produk'));
            $qtyRule("items.{$index}.qty", $item['qty'], function ($message) use ($index) {
                throw \Illuminate\Validation\ValidationException::withMessages(["items.{$index}.qty" => $message]);
            });
        }
    }

    /** Ganti seluruh baris barang draft dengan isi form (belum menyentuh stok). */
    private function syncItems(OutletPurchase $purchase, array $items): void
    {
        $purchase->items()->delete();
        $subtotal = 0;

        foreach (array_values($items) as $index => $item) {
            $qty = Qty::normalize($item['qty']);
            $hargaBeli = (float) $item['harga_beli'];
            // Subtotal dibulatkan ke rupiah sekali per baris (qty bisa 0,5 kg).
            $lineSubtotal = Qty::money($qty, $hargaBeli);

            OutletPurchaseItem::create([
                'outlet_purchase_id' => $purchase->id,
                'product_id' => (int) $item['product_id'],
                'owner_stock_id' => null, // baru terisi saat dikonfirmasi
                'qty' => $qty,
                'harga_beli' => $hargaBeli,
                'subtotal' => $lineSubtotal,
                'batch_number' => ($item['batch_number'] ?? null) ?: $purchase->code.'-'.($index + 1),
                'expired_at' => ($item['expired_at'] ?? null) ?: null,
            ]);
            $subtotal += $lineSubtotal;
        }

        $purchase->update(['subtotal' => $subtotal]);
    }

    private function newCode(): string
    {
        do {
            $code = 'POUT-'.now()->format('YmdHis').'-'.random_int(10, 99);
        } while (OutletPurchase::withTrashed()->where('code', $code)->exists());

        return $code;
    }

    /**
     * Pastikan user boleh mengakses outlet milik pembelian ini.
     * Memakai request terpisah (probe) supaya isian form (mis. outlet_id saat edit) tidak tertimpa.
     */
    private function authorizeOutlet(OutletPurchase $purchase): void
    {
        $probe = Request::create('/', 'GET', ['outlet_id' => $purchase->outlet_id]);
        $probe->setUserResolver(fn () => auth()->user());
        OutletAccess::id($probe);
    }

    /** Draft dikelola pembuatnya; owner & superadmin boleh membantu bila pembuatnya berhalangan. */
    private function canManageDraft(OutletPurchase $purchase): bool
    {
        $user = auth()->user();

        return $user !== null
            && ((int) $purchase->created_by === (int) $user->id || $user->canAccess('owner'));
    }

    private function authorizeDraftOwner(OutletPurchase $purchase): void
    {
        abort_unless(
            $this->canManageDraft($purchase),
            403,
            'Draft ini hanya bisa dikelola oleh pembuatnya (atau owner/superadmin).'
        );
    }

    private function ensurePurchaseAccess(): void
    {
        abort_unless(auth()->user()?->canAccess('admin-gudang', 'owner', 'staff-outlet'), 403);
    }
}
