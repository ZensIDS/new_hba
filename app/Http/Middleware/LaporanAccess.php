<?php

namespace App\Http\Middleware;

use App\Support\LaporanCatalog;
use Closure;
use Illuminate\Http\Request;

/**
 * Tahap H (K3): Admin Pusat tidak boleh membuka halaman Laporan maupun export
 * laporan massal lewat URL langsung. Export per-dokumen (ada parameter id, mis.
 * cetak PO / picking list / retur) tetap diizinkan karena dipakai dari halaman lain.
 */
class LaporanAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user  = $request->user();
        $route = $request->route();
        $name  = $route?->getName();

        if ($user && $user->isAdmin() && $name && str_starts_with($name, 'laporan.')) {
            $isIndex = in_array($name, ['laporan.index', 'laporan.outlet.index'], true);

            $hasDocumentParam = collect($route->parameters())
                ->filter(fn ($value) => $value !== null && $value !== '')
                ->isNotEmpty();

            if ($isIndex || (! $hasDocumentParam && in_array($name, LaporanCatalog::catalogRoutes(), true))) {
                abort(403, 'Anda tidak memiliki akses ke menu Laporan.');
            }
        }

        return $next($request);
    }
}