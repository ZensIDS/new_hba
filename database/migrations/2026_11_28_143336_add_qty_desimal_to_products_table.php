<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tahap A1 (todolist_qty_desimal.md): penanda produk yang boleh qty pecahan (1,25 kg).
     * Produk bersatuan kg / gram / liter / ml otomatis ditandai; sisanya tetap bulat.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'qty_desimal')) {
            Schema::table('products', function (Blueprint $table) {
                $table->boolean('qty_desimal')->default(false)->after('satuan');
            });
        }

        $units = ['kg', 'kilo', 'kilogram', 'gram', 'gr', 'g', 'liter', 'ltr', 'l', 'ml', 'mililiter'];

        DB::table('products')
            ->whereIn(DB::raw('LOWER(TRIM(satuan))'), $units)
            ->update(['qty_desimal' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'qty_desimal')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('qty_desimal');
            });
        }
    }
};