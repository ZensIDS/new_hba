<?php

namespace App\Exports;

use App\Exports\Support\BaseReportExport as Base;
use App\Exports\Support\TableReportSheet;
use App\Models\Outlet;
use App\Services\HppBatchReportService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Laporan HPP Batch & Margin Outlet — tiga sheet:
 *   1. "Ringkasan Produk"     : per produk, berapa HPP berbeda yang terjual, HPP terbaru, laba, margin.
 *   2. "Penjualan per Batch"  : per baris nota, HPP batch yang terjual vs HPP terbaru acuan harga jual.
 *   3. "Posisi Batch Stok"    : batch yang masih ada sekarang, urutan FIFO, dan batch acuan harga jual.
 *
 * Angka dihitung di HppBatchReportService (satu sumber), export hanya menyusun kolom.
 */
class OutletHppBatchExport implements WithMultipleSheets
{
    private ?array $data = null;

    public function __construct(private readonly Request $request) {}

    protected function data(): array
    {
        return $this->data ??= app(HppBatchReportService::class)->hppBatch($this->request);
    }

    public function fileName(): string
    {
        $d = $this->data();

        return Base::fileName('HPP-Batch-Outlet', $d['mulai'] ?? null, $d['selesai'] ?? null);
    }

    public function sheets(): array
    {
        $d = $this->data();
        $period = Base::periodLabel($d['mulai'] ?? null, $d['selesai'] ?? null);
        $filters = $this->filterTexts($d);

        $summary = new TableReportSheet(
            'Ringkasan HPP per Produk',
            [
                Base::col('No', 'no'),
                Base::col('Outlet', 'text', 20),
                Base::col('Barcode', 'code', 17),
                Base::col('Produk', 'text', 36, ['wrap' => true]),
                Base::col('Qty Terjual', 'qty', 12, ['sum' => true]),
                Base::col('Satuan', 'center', 9),
                Base::col('Jumlah HPP Berbeda', 'int', 12),
                Base::col('HPP Terendah', 'money', 14),
                Base::col('HPP Tertinggi', 'money', 14),
                Base::col('HPP Rata-rata Terjual', 'money', 16),
                Base::col('HPP Terbaru Saat Ini', 'money', 16),
                Base::col('Harga Jual Rata-rata', 'money', 16),
                Base::col('Penjualan Bersih', 'money', 17, ['sum' => true]),
                Base::col('Total HPP', 'money', 17, ['sum' => true]),
                Base::col('Laba', 'money', 17, ['sum' => true]),
                Base::col('Margin (%)', 'dec', 12),
            ],
            fn () => collect($d['products'] ?? [])->map(fn ($r) => [
                $r['outlet'],
                $r['barcode'],
                $r['product'],
                $r['qty'],
                $r['satuan'],
                $r['jumlah_hpp'],
                $r['hpp_min'],
                $r['hpp_max'],
                $r['hpp_rata'],
                $r['hpp_terbaru'],
                $r['harga_rata'],
                $r['net_sales'],
                $r['hpp_total'],
                $r['profit'],
                round($r['margin'], 2),
            ]),
            ['sheet' => 'Ringkasan Produk', 'period' => $period, 'filters' => $filters]
        );

        $detail = new TableReportSheet(
            'Penjualan per Batch (HPP Lama vs HPP Baru)',
            [
                Base::col('No', 'no'),
                Base::col('Tanggal', 'datetime', 17),
                Base::col('Invoice', 'code', 20),
                Base::col('Outlet', 'text', 20),
                Base::col('Barcode', 'code', 17),
                Base::col('Produk', 'text', 36, ['wrap' => true]),
                Base::col('Batch Terjual', 'text', 18),
                Base::col('Batch Masuk', 'date', 12),
                Base::col('Qty', 'qty', 9, ['sum' => true]),
                Base::col('HPP Batch (Biaya Asli)', 'money', 16),
                Base::col('HPP Terbaru (Acuan Harga Jual)', 'money', 18),
                Base::col('Selisih HPP (Acuan - Batch)', 'money', 16),
                Base::col('Harga Jual/Unit', 'money', 15),
                Base::col('Voucher', 'money', 12, ['sum' => true]),
                Base::col('Penjualan Bersih', 'money', 16, ['sum' => true]),
                Base::col('Total HPP Batch', 'money', 16, ['sum' => true]),
                Base::col('Laba', 'money', 15, ['sum' => true]),
                Base::col('Margin (%)', 'dec', 11),
                Base::col('Efek Selisih HPP ke Laba', 'money', 17, ['sum' => true]),
            ],
            fn () => collect($d['rows'] ?? [])->map(fn ($r) => [
                $r['tanggal'],
                $r['invoice'],
                $r['outlet'],
                $r['barcode'],
                $r['product'],
                $r['batch'],
                $r['batch_masuk'],
                $r['qty'],
                $r['hpp_batch'],
                $r['hpp_acuan'],
                $r['selisih_hpp'],
                $r['unit_price'],
                $r['voucher'],
                $r['net_sales'],
                $r['hpp_total'],
                $r['profit'],
                round($r['margin'], 2),
                $r['efek_selisih'],
            ]),
            ['sheet' => 'Penjualan per Batch', 'period' => $period, 'filters' => $filters, 'logo' => false]
        );

        $stock = new TableReportSheet(
            'Posisi Batch Stok Saat Ini',
            [
                Base::col('No', 'no'),
                Base::col('Outlet', 'text', 20),
                Base::col('Barcode', 'code', 17),
                Base::col('Produk', 'text', 36, ['wrap' => true]),
                Base::col('Kategori', 'text', 18),
                Base::col('Batch', 'text', 18),
                Base::col('Batch Masuk', 'date', 12),
                Base::col('Kedaluwarsa', 'date', 12),
                Base::col('Qty Sisa', 'qty', 10, ['sum' => true]),
                Base::col('Satuan', 'center', 9),
                Base::col('HPP Batch', 'money', 14),
                Base::col('HPP Terbaru (Acuan)', 'money', 16),
                Base::col('Selisih HPP', 'money', 13),
                Base::col('Urutan Terjual (FIFO)', 'center', 14),
                Base::col('Batch Acuan Harga Jual', 'center', 14),
                Base::col('Harga Jual Saat Ini', 'money', 16),
                Base::col('Laba/Unit dari Batch Ini', 'money', 16),
                Base::col('Nilai Persediaan (HPP Batch)', 'money', 18, ['sum' => true]),
            ],
            fn () => collect($d['stock'] ?? [])->map(fn ($r) => [
                $r['outlet'],
                $r['barcode'],
                $r['product'],
                $r['category'],
                $r['batch'],
                $r['batch_masuk'],
                $r['expired_at'],
                $r['qty'],
                $r['satuan'],
                $r['hpp_batch'],
                $r['hpp_acuan'],
                $r['selisih_hpp'],
                $r['fifo'],
                $r['is_reference'],
                $r['sell_price'],
                $r['profit_unit'],
                $r['nilai'],
            ]),
            ['sheet' => 'Posisi Batch Stok', 'period' => 'Posisi per '.now()->format('d/m/Y H:i'), 'filters' => $filters, 'logo' => false]
        );

        return [$summary, $detail, $stock];
    }

    /** @return string[] */
    private function filterTexts(array $d): array
    {
        $outlet = ! empty($d['outlet_id']) ? optional(Outlet::find($d['outlet_id']))->name : null;

        return [
            'Outlet: '.($outlet ?? 'Semua Outlet'),
            'HPP Batch = biaya asli batch yang terjual (dasar laba). HPP Terbaru = HPP batch terbaru yang tersedia (dasar harga jual).',
        ];
    }
}
