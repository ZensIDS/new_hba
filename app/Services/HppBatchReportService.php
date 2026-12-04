<?php

namespace App\Services;

use App\Models\OutletPrice;
use App\Models\OwnerStock;
use App\Support\Qty;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Laporan "HPP Batch & Margin" — membuat terlihat HPP lama vs HPP baru.
 *
 * Aturan sistem (tidak diubah di sini, hanya diperlihatkan):
 *   - Stok keluar FIFO per batch (batch tertua dulu).
 *   - HPP BATCH   = biaya asli batch yang terjual -> dipakai untuk LABA.
 *   - HPP TERBARU = HPP batch terbaru yang masih tersedia -> dipakai untuk HARGA JUAL
 *                   (untuk semua batch). Lihat LatestHpp.
 *
 * Tiap baris nota (penjualan_items) menyimpan hpp = HPP batch, sedangkan
 * hpp_setelah_pajak - pajak_amount = HPP terbaru yang dipakai menghitung harga saat itu,
 * jadi HPP acuan harga jual bisa dibaca ulang tanpa kolom/migration baru.
 *
 * Turunan OutletLaporanService supaya memakai ulang filter outlet, rentang tanggal,
 * query penjualan, perhitungan retur, dan alokasi voucher yang sama dengan Laporan
 * Penjualan (angka konsisten). File service lama tidak perlu diubah.
 */
class HppBatchReportService extends OutletLaporanService
{
    public function hppBatch(Request $request): array
    {
        [$start, $end] = $this->dateRange($request);
        $outletId = $this->outletId($request);

        $sales = $this->saleQuery($start, $end, $outletId)
            ->with([
                'outlet',
                'items.product',
                'items.ownerStock' => fn ($query) => $query->withTrashed(),
                'vouchers.products',
            ])
            ->orderBy('created_at')->orderBy('id')->get();

        $returnedByItem = $this->returnedQuantities($end, $outletId);
        $rows = collect();

        foreach ($sales as $sale) {
            $voucherByItem = $this->voucherAllocation($sale);

            foreach ($sale->items as $item) {
                $returned = (float) ($returnedByItem[$item->id] ?? 0);
                $qty = Qty::normalize(max(0, (float) $item->qty - $returned));
                if ($qty <= 0) {
                    continue;
                }

                $ratio = (float) $item->qty > 0 ? $qty / (float) $item->qty : 0;
                $product = $item->product;
                $batch = $item->ownerStock;

                $hppBatch = (float) ($item->hpp ?? $batch?->hpp ?? $product?->harga_beli ?? 0);
                $hppAcuan = $this->referenceHpp($item, $hppBatch);

                $unitPrice = (float) ($item->price ?? 0);
                $voucher = (float) ($voucherByItem[$item->id] ?? 0) * $ratio;
                $netSales = $unitPrice * $qty - $voucher;
                $hppTotal = $hppBatch * $qty;
                $profit = $netSales - $hppTotal;
                $diff = $hppAcuan - $hppBatch;

                $rows->push([
                    'tanggal' => $sale->created_at,
                    'invoice' => $sale->nomor_tampil ?? '-',
                    'outlet_id' => (int) $sale->outlet_id,
                    'outlet' => $sale->outlet?->name ?? '-',
                    'product_id' => (int) $item->product_id,
                    'barcode' => $product?->code ?? '-',
                    'product' => $product?->name ?? '-',
                    'satuan' => $product?->satuan ?? 'PCS',
                    'batch' => $this->batchLabel($batch),
                    'batch_masuk' => $batch?->created_at,
                    'qty' => $qty,
                    'hpp_batch' => $hppBatch,
                    'hpp_acuan' => $hppAcuan,
                    'selisih_hpp' => $diff,
                    'unit_price' => $unitPrice,
                    'voucher' => $voucher,
                    'net_sales' => $netSales,
                    'hpp_total' => $hppTotal,
                    'profit' => $profit,
                    'margin' => $netSales > 0 ? $profit / $netSales * 100 : 0.0,
                    'efek_selisih' => $diff * $qty,
                ]);
            }
        }

        $rows = $rows->sortBy([['outlet', 'asc'], ['tanggal', 'asc'], ['invoice', 'asc']])->values();

        $netSalesTotal = (float) $rows->sum('net_sales');
        $profitTotal = (float) $rows->sum('profit');

        $stock = $this->batchPositions($outletId);

        return [
            'rows' => $rows,
            'products' => $this->productSummary($rows),
            'stock' => $stock,
            'summary' => [
                'total_qty' => Qty::normalize($rows->sum('qty')),
                'total_penjualan_bersih' => $netSalesTotal,
                'total_hpp' => (float) $rows->sum('hpp_total'),
                'total_laba' => $profitTotal,
                'margin' => $netSalesTotal > 0 ? $profitTotal / $netSalesTotal * 100 : 0.0,
                'total_persediaan' => (float) $stock->sum('nilai'),
            ],
            ...$this->filters($request),
        ];
    }

    /**
     * HPP terbaru yang dipakai menghitung harga jual pada saat nota dibuat.
     * Dibaca dari snapshot nota: hpp_setelah_pajak - pajak_amount. Nota yang tidak
     * punya snapshot itu memakai HPP batch.
     */
    protected function referenceHpp($item, float $fallback): float
    {
        $afterTax = $item->hpp_setelah_pajak;
        if ($afterTax === null || (float) $afterTax <= 0) {
            return $fallback;
        }

        return max(0.0, (float) $afterTax - (float) ($item->pajak_amount ?? 0));
    }

    protected function batchLabel(?OwnerStock $batch): string
    {
        if (! $batch) {
            return '-';
        }

        $number = trim((string) ($batch->batch_number ?? ''));

        return $number !== '' ? $number : 'Batch #'.$batch->id;
    }

    /** Ringkasan per outlet + produk dari baris penjualan per batch. */
    protected function productSummary(Collection $rows): Collection
    {
        $latestByOutlet = [];
        foreach ($rows->groupBy('outlet_id') as $outletId => $outletRows) {
            $latestByOutlet[$outletId] = app(LatestHpp::class)
                ->forProducts((int) $outletId, $outletRows->pluck('product_id')->all());
        }

        return $rows->groupBy(fn ($row) => $row['outlet_id'].'-'.$row['product_id'])
            ->map(function ($group) use ($latestByOutlet) {
                $first = $group->first();
                $qty = Qty::normalize($group->sum('qty'));
                $netSales = (float) $group->sum('net_sales');
                $hppTotal = (float) $group->sum('hpp_total');
                $profit = $netSales - $hppTotal;
                $hppValues = $group->pluck('hpp_batch')->map(fn ($v) => round((float) $v, 2));

                return [
                    'outlet' => $first['outlet'],
                    'barcode' => $first['barcode'],
                    'product' => $first['product'],
                    'satuan' => $first['satuan'],
                    'qty' => $qty,
                    'jumlah_hpp' => $hppValues->unique()->count(),
                    'hpp_min' => (float) $hppValues->min(),
                    'hpp_max' => (float) $hppValues->max(),
                    'hpp_rata' => $qty > 0 ? $hppTotal / $qty : 0.0,
                    'hpp_terbaru' => (float) ($latestByOutlet[$first['outlet_id']][$first['product_id']] ?? 0),
                    'harga_rata' => $qty > 0 ? $netSales / $qty : 0.0,
                    'net_sales' => $netSales,
                    'hpp_total' => $hppTotal,
                    'profit' => $profit,
                    'margin' => $netSales > 0 ? $profit / $netSales * 100 : 0.0,
                ];
            })
            ->sortBy([['outlet', 'asc'], ['product', 'asc']])
            ->values();
    }

    /**
     * Posisi batch stok outlet saat ini (qty > 0): HPP tiap batch, urutan terjual (FIFO),
     * batch mana yang menjadi acuan harga jual, dan harga jual yang berlaku sekarang.
     */
    protected function batchPositions(?int $outletId): Collection
    {
        $stocks = OwnerStock::query()
            ->with(['owner', 'product.category', 'stock'])
            ->where('qty', '>', 0)
            ->when($outletId, fn ($query) => $query->where('owner_id', $outletId))
            ->orderBy('owner_id')->orderBy('product_id')->orderBy('created_at')->orderBy('id')
            ->get();

        $rules = OutletPrice::query()
            ->currentlyActive()
            ->when($outletId, fn ($query) => $query->where('outlet_id', $outletId))
            ->get()->keyBy(fn ($rule) => $rule->outlet_id.'-'.$rule->product_id);

        $latest = app(LatestHpp::class);
        $calculator = app(PriceCalculator::class);
        $today = today()->toDateString();
        $isExpired = fn ($stock) => $stock->expired_at && $stock->expired_at->toDateString() < $today;

        $rows = collect();

        foreach ($stocks->groupBy(fn ($stock) => $stock->owner_id.'-'.$stock->product_id) as $key => $group) {
            $first = $group->first();
            $product = $first->product;

            // Sama dengan LatestHpp: batch tersedia (belum kedaluwarsa) dulu, bila tidak ada pakai semua.
            $available = $group->reject($isExpired)->values();
            $pool = $available->isNotEmpty() ? $available : $group;
            $referenceHpp = $latest->fromLoaded($pool, $product?->harga_beli);
            $referenceId = $pool->sortBy([['created_at', 'desc'], ['id', 'desc']])->first()?->id;

            $sellPrice = $product
                ? (float) $calculator->calculateItem($referenceHpp, $rules->get($key), $product)['price']
                : 0.0;

            foreach ($group as $stock) {
                $expired = $isExpired($stock);
                $fifo = $expired ? null : $available->search(fn ($s) => $s->id === $stock->id);
                $hpp = (float) ($stock->hpp ?? $stock->stock?->harga_beli ?? $product?->harga_beli ?? 0);
                $qty = Qty::normalize($stock->qty);

                $rows->push([
                    'outlet_id' => (int) $stock->owner_id,
                    'outlet' => $stock->owner?->name ?? '-',
                    'barcode' => $product?->code ?? '-',
                    'product' => $product?->name ?? '-',
                    'category' => $product?->category?->name ?? '-',
                    'batch' => $this->batchLabel($stock),
                    'batch_masuk' => $stock->created_at,
                    'expired_at' => $stock->expired_at,
                    'qty' => $qty,
                    'satuan' => $product?->satuan ?? 'PCS',
                    'hpp_batch' => $hpp,
                    'hpp_acuan' => $referenceHpp,
                    'selisih_hpp' => $referenceHpp - $hpp,
                    'fifo' => $expired ? 'Kedaluwarsa' : (string) (($fifo === false || $fifo === null ? 0 : $fifo) + 1),
                    'is_reference' => (int) $stock->id === (int) $referenceId ? 'Ya' : '-',
                    'sell_price' => $sellPrice,
                    'profit_unit' => $sellPrice - $hpp,
                    'nilai' => $hpp * $qty,
                ]);
            }
        }

        return $rows->values();
    }
}
