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

class OutletPurchaseController extends Controller
{
    public function index(Request $request)
    {
        $this->ensurePurchaseAccess();
        $outletId = OutletAccess::id($request, false);
        $purchases = OutletPurchase::with(['outlet', 'supplier', 'items'])
            ->when($outletId, fn ($query) => $query->where('outlet_id', $outletId))
            ->latest('purchase_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('outlet-purchases.index', compact('purchases'));
    }

    public function create(Request $request)
    {
        $this->ensurePurchaseAccess();
        return view('outlet-purchases.create', [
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
     * Mengembalikan {product_id: hpp}.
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

    public function store(Request $request, OutletStockService $stockService)
    {
        $this->ensurePurchaseAccess();
        $request->merge([
            'paid_amount' => IndonesianNumber::parse($request->input('paid_amount')),
            'items' => collect($request->input('items', []))->map(function ($item) {
                $item['harga_beli'] = IndonesianNumber::parse($item['harga_beli'] ?? null);
                // Qty boleh koma ("1,25") atau titik; dinormalkan sebelum validasi.
                if (array_key_exists('qty', $item)) {
                    $item['qty'] = Qty::parse($item['qty']) ?? $item['qty'];
                }
                return $item;
            })->all(),
        ]);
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
        $outletId = OutletAccess::id($request);

        // Produk non-desimal harus bulat; produk desimal maksimal 3 angka di belakang koma.
        $productsById = Product::whereIn('id', collect($request->items)->pluck('product_id')->unique()->values())
            ->get()->keyBy('id');
        foreach ($request->items as $index => $item) {
            $product = $productsById->get((int) $item['product_id']);
            $qtyRule = Qty::rule((bool) $product?->allowsDecimalQty(), 'Qty ' . ($product?->name ?? 'produk'));
            $qtyRule("items.{$index}.qty", $item['qty'], function ($message) use ($index) {
                throw \Illuminate\Validation\ValidationException::withMessages(["items.{$index}.qty" => $message]);
            });
        }

        $purchase = DB::transaction(function () use ($request, $outletId, $stockService) {
            $code = 'POUT-' . now()->format('YmdHis') . '-' . random_int(10, 99);
            $purchase = OutletPurchase::create([
                'code' => $code,
                'outlet_id' => $outletId,
                'supplier_id' => $request->supplier_id,
                'created_by' => auth()->id(),
                'purchase_date' => $request->purchase_date,
                'invoice_number' => $request->invoice_number,
                'paid_amount' => $request->input('paid_amount', 0),
                'payment_method' => $request->payment_method,
                'status' => 'received',
                'notes' => $request->notes,
            ]);
            $subtotal = 0;

            foreach ($request->items as $index => $item) {
                $qty = Qty::normalize($item['qty']);
                $hargaBeli = (float) $item['harga_beli'];
                // Subtotal dibulatkan ke rupiah sekali per baris (qty bisa 0,5 kg).
                $lineSubtotal = Qty::money($qty, $hargaBeli);
                $product = Product::findOrFail($item['product_id']);
                $batch = $item['batch_number'] ?: $purchase->code . '-' . ($index + 1);

                $ownerStock = $stockService->receive(
                    $outletId,
                    $product->id,
                    $qty,
                    $hargaBeli,
                    [
                        'expired_at' => $item['expired_at'] ?? null,
                        'batch_number' => $batch,
                        'source_type' => OutletPurchase::class,
                        'source_id' => $purchase->id,
                        'notes' => "Pembelian langsung outlet {$purchase->code} dari supplier",
                    ],
                    OutletPurchase::class,
                    $purchase->id,
                    auth()->user()
                );

                OutletPurchaseItem::create([
                    'outlet_purchase_id' => $purchase->id,
                    'product_id' => $product->id,
                    'owner_stock_id' => $ownerStock->id,
                    'qty' => $qty,
                    'harga_beli' => $hargaBeli,
                    'subtotal' => $lineSubtotal,
                    'batch_number' => $batch,
                    'expired_at' => $item['expired_at'] ?? null,
                ]);
                $subtotal += $lineSubtotal;
            }

            $purchase->update(['subtotal' => $subtotal]);

            return $purchase;
        });

        return redirect()->route('outlet-purchases.show', $purchase)->with('toast_success', 'Pembelian langsung dan stock toko berhasil disimpan.');
    }

    public function show(OutletPurchase $outletPurchase)
    {
        $this->ensurePurchaseAccess();
        $request = request();
        $request->merge(['outlet_id' => $outletPurchase->outlet_id]);
        OutletAccess::id($request);

        return view('outlet-purchases.show', [
            'purchase' => $outletPurchase->load(['outlet', 'supplier', 'creator', 'items.product']),
        ]);
    }

    private function ensurePurchaseAccess(): void
    {
        abort_unless(auth()->user()?->canAccess('admin-gudang', 'owner', 'staff-outlet'), 403);
    }
}