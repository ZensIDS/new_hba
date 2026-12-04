<?php

namespace App\Http\Controllers;

use App\Models\PenjualanDraft;
use App\Models\User;
use App\Services\CashierSaleService;
use App\Support\InvoiceNumber;
use App\Support\OutletAccess;
use App\Support\PenjualanFilter;
use App\Support\Qty;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Draft / hold penjualan kasir (POS /outlet/{id}).
 * Simpan dari keranjang -> pratinjau invoice -> (edit | hapus | proses jadi invoice).
 * Stok baru berkurang dan nomor invoice baru dibuat saat PROSES (confirm).
 */
class PenjualanDraftController extends Controller
{
    /** Daftar draft yang boleh dikelola user di outlet ini (untuk modal "Draft" di kasir). */
    public function index(Request $request)
    {
        $outletId = OutletAccess::id($request);

        $drafts = PenjualanDraft::open()
            ->where('outlet_id', $outletId)
            ->when(! $this->isPrivileged(), fn ($q) => $q->where('created_by', $request->user()->id))
            ->with(['customer:id,name', 'creator:id,name', 'items.product:id,name,satuan'])
            ->latest('id')
            ->get()
            ->map(fn (PenjualanDraft $d) => [
                'id' => $d->id,
                'customer' => $d->customer?->name ?? 'Umum',
                'creator' => $d->creator?->name,
                'created_at' => $d->created_at?->format('d/m/Y H:i'),
                'item_count' => $d->items->count(),
                'items' => $d->items->take(3)->map(fn ($i) => ($i->product?->name ?? 'Produk').' x'.Qty::format($i->qty))->values(),
                'more' => max(0, $d->items->count() - 3),
                'preview_url' => route('penjualan-drafts.show', $d),
            ]);

        return response()->json($drafts);
    }

    /** Simpan isi keranjang kasir sebagai draft, lalu kosongkan keranjang. Stok TIDAK berubah. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'outlet_id' => 'nullable|integer|exists:outlets,id',
            'customer_id' => 'nullable|exists:users,id',
            'note' => 'nullable|string|max:255',
        ]);
        $outletId = OutletAccess::id($request);
        $user = $request->user();

        $draft = DB::transaction(function () use ($user, $outletId, $data) {
            // Serialkan penulisan keranjang user (sama seperti CartController).
            User::whereKey($user->getKey())->lockForUpdate()->first();

            $rows = DB::table('user_cart')
                ->where('user_id', $user->getKey())
                ->where('outlet_id', (string) $outletId)
                ->get();
            if ($rows->isEmpty()) {
                return null;
            }

            $draft = PenjualanDraft::create([
                'outlet_id' => $outletId,
                'customer_id' => filled($data['customer_id'] ?? null) ? $data['customer_id'] : null,
                'created_by' => $user->getKey(),
                'note' => $data['note'] ?? null,
                'status' => PenjualanDraft::STATUS_DRAFT,
            ]);

            foreach ($rows->groupBy('product_id') as $productId => $group) {
                $draft->items()->create([
                    'product_id' => $productId,
                    'qty' => Qty::normalize($group->sum(fn ($r) => (float) $r->qty)),
                ]);
            }

            DB::table('user_cart')
                ->where('user_id', $user->getKey())
                ->where('outlet_id', (string) $outletId)
                ->delete();

            return $draft;
        });

        if (! $draft) {
            return response()->json(['message' => 'Belum ada produk di pesanan.'], 422);
        }

        return response()->json([
            'success' => true,
            'id' => $draft->id,
            'preview_url' => route('penjualan-drafts.show', $draft),
        ], 201);
    }

    /** Pratinjau invoice (nota A4 bertanda DRAFT). Tidak menulis apa pun. */
    public function show(PenjualanDraft $penjualanDraft, CashierSaleService $sales)
    {
        $draft = $penjualanDraft;
        $this->authorizeDraft($draft);

        if (! $draft->isDraft()) {
            return $this->alreadyProcessed($draft);
        }

        $draft->load(['outlet', 'customer', 'items.product']);

        try {
            $penjualan = $sales->previewDraft($draft);
        } catch (RuntimeException $e) {
            // Mis. stok tidak cukup: tetap tampilkan isi draft + alasan, tombol proses dinonaktifkan.
            return view('penjualan-drafts.error', ['draft' => $draft, 'error' => $e->getMessage()]);
        }

        return view('penjualan.print-a4', [
            'penjualan' => $penjualan,
            'draft' => $draft,
            'banks' => \App\Models\Bank::orderBy('id')->limit(3)->get(),
            'invoiceNumber' => 'DRAFT',
            'printDates' => InvoiceNumber::printDatesFor($draft->outlet, now()),
        ]);
    }

    /** Kembalikan isi draft ke keranjang kasir untuk diedit; draft lama dihapus (simpan lagi bila perlu). */
    public function resume(Request $request, PenjualanDraft $penjualanDraft)
    {
        $draft = $penjualanDraft;
        $this->authorizeDraft($draft);
        $user = $request->user();
        $replace = $request->boolean('replace');

        $result = DB::transaction(function () use ($draft, $user, $replace) {
            User::whereKey($user->getKey())->lockForUpdate()->first();
            $locked = PenjualanDraft::whereKey($draft->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isDraft()) {
                return ['error' => 'Draft ini sudah diproses atau dihapus.', 'status' => 409];
            }

            $cartQuery = DB::table('user_cart')
                ->where('user_id', $user->getKey())
                ->where('outlet_id', (string) $locked->outlet_id);
            if ((clone $cartQuery)->exists()) {
                if (! $replace) {
                    return ['error' => 'Keranjang kasir masih berisi produk.', 'status' => 409, 'need_replace' => true];
                }
                (clone $cartQuery)->delete();
            }

            foreach ($locked->items()->get() as $item) {
                DB::table('user_cart')->insert([
                    'user_id' => $user->getKey(),
                    'product_id' => $item->product_id,
                    'outlet_id' => (string) $locked->outlet_id,
                    'owner_stock_id' => null,
                    'qty' => $item->qty,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $customerId = $locked->customer_id;
            $outletId = $locked->outlet_id;
            $locked->delete(); // item ikut terhapus (cascade)

            return ['ok' => true, 'customer_id' => $customerId, 'outlet_id' => $outletId];
        });

        if ($request->expectsJson()) {
            if (isset($result['error'])) {
                return response()->json(Arr::only($result, ['error', 'need_replace']) + ['message' => $result['error']], $result['status']);
            }

            return response()->json(['success' => true, 'customer_id' => $result['customer_id']]);
        }

        if (isset($result['error'])) {
            return back()->with('toast_error', $result['error'].' Simpan sebagai draft atau kosongkan dulu dari layar kasir.');
        }

        return redirect()->route('outlet.show', $result['outlet_id'])
            ->with('pos_customer_id', $result['customer_id'])
            ->with('toast_success', 'Draft dikembalikan ke keranjang. Ubah pesanan lalu pratinjau lagi.');
    }

    /** PROSES: baru di sini nomor invoice dibuat dan stok dikurangi. */
    public function confirm(Request $request, PenjualanDraft $penjualanDraft, CashierSaleService $sales)
    {
        $draft = $penjualanDraft;
        $this->authorizeDraft($draft);

        if (! $draft->isDraft()) {
            return $this->alreadyProcessed($draft);
        }

        try {
            $order = $sales->checkoutDraft($draft, $request->user());
        } catch (RuntimeException $e) {
            return redirect()->route('penjualan-drafts.show', $draft)->with('toast_error', $e->getMessage());
        }

        // Sama seperti alur lama: lanjut ke halaman nota untuk memilih format & mencetak.
        return redirect()->route('penjualan.print', [$order])
            ->with('toast_success', 'Invoice '.$order->nomor_tampil.' dibuat.');
    }

    public function destroy(Request $request, PenjualanDraft $penjualanDraft)
    {
        $draft = $penjualanDraft;
        $this->authorizeDraft($draft);
        $outletId = $draft->outlet_id;

        $deleted = DB::transaction(function () use ($draft) {
            $locked = PenjualanDraft::whereKey($draft->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isDraft()) {
                return false;
            }
            $locked->delete(); // item ikut terhapus (cascade)

            return true;
        });

        if ($request->expectsJson()) {
            return $deleted
                ? response()->json(['success' => true])
                : response()->json(['message' => 'Draft ini sudah diproses atau dihapus.'], 409);
        }

        return redirect()->route('outlet.show', $outletId)->with(
            $deleted ? 'toast_success' : 'toast_error',
            $deleted ? 'Draft dihapus. Stok tidak berubah.' : 'Draft ini sudah diproses atau dihapus.'
        );
    }

    private function alreadyProcessed(PenjualanDraft $draft)
    {
        if ($draft->penjualan_id) {
            return redirect()->route('penjualan.print', [$draft->penjualan_id])
                ->with('toast_error', 'Draft ini sudah diproses menjadi invoice.');
        }

        return redirect()->route('outlet.show', $draft->outlet_id)
            ->with('toast_error', 'Draft ini sudah diproses.');
    }

    /** Owner/superadmin boleh mengelola semua draft; lainnya hanya draft buatannya sendiri di outletnya. */
    private function authorizeDraft(PenjualanDraft $draft): void
    {
        $user = auth()->user();
        abort_unless($user, 403);

        if (PenjualanFilter::isOutletBound($user)) {
            abort_unless(
                $user->outlet_id && (int) $draft->outlet_id === (int) $user->outlet_id,
                403,
                'Anda tidak memiliki akses ke draft outlet lain.'
            );
        }

        abort_unless(
            (int) $draft->created_by === (int) $user->id || $this->isPrivileged(),
            403,
            'Draft ini hanya bisa dikelola oleh pembuatnya (atau owner/superadmin).'
        );
    }

    private function isPrivileged(): bool
    {
        return (bool) auth()->user()?->canAccess('owner');
    }
}
