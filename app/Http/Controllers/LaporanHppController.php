<?php

namespace App\Http\Controllers;

use App\Exports\OutletHppBatchExport;
use App\Services\HppBatchReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Laporan HPP Batch & Margin Outlet (menu Laporan Outlet > Stok).
 * Dipisah dari LaporanController supaya file besar itu tidak perlu diubah;
 * route tetap bernama laporan.outlet.* agar ikut katalog & hak akses laporan.
 */
class LaporanHppController extends Controller
{
    public function export(Request $request)
    {
        $export = new OutletHppBatchExport($request);

        return Excel::download($export, $export->fileName());
    }

    public function pdf(Request $request)
    {
        $data = app(HppBatchReportService::class)->hppBatch($request);
        $data['settings'] = $this->settings();

        return Pdf::loadView('exports.pdf.outlet.hpp-batch', $data)
            ->setPaper('a4', 'landscape')
            ->stream('Laporan_Outlet_HPP_Batch.pdf');
    }

    protected function settings(): array
    {
        $json = Storage::disk('public')->get('settings.json');

        return $json ? (json_decode($json, true) ?? []) : [];
    }
}
