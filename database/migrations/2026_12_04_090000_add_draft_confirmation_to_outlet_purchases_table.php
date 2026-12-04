<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Belanja langsung toko: status DRAFT dulu, stok baru bertambah setelah dikonfirmasi.
 *
 * Kolom `status` sudah ada (default 'received'). Nilai baru: 'draft'.
 *  - draft    : belum menambah stok, boleh diedit / ditambah barang / dihapus.
 *  - received : sudah dikonfirmasi ("Simpan & Tambah Stok"), stok & kartu stok sudah bertambah.
 * Data lama berstatus 'received' dan tidak berubah; hanya diisi tanggal konfirmasinya agar riwayatnya lengkap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlet_purchases', function (Blueprint $table) {
            $table->timestamp('confirmed_at')->nullable()->after('status');
            $table->foreignId('confirmed_by')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
            $table->index(['outlet_id', 'status'], 'outlet_purchases_outlet_status_index');
        });

        DB::table('outlet_purchases')
            ->where('status', 'received')
            ->whereNull('confirmed_at')
            ->update([
                'confirmed_at' => DB::raw('created_at'),
                'confirmed_by' => DB::raw('created_by'),
            ]);
    }

    public function down(): void
    {
        // Draft yang belum dikonfirmasi tidak punya stok; dianggap tidak ada saat rollback.
        DB::table('outlet_purchases')->where('status', 'draft')->delete();

        Schema::table('outlet_purchases', function (Blueprint $table) {
            $table->dropIndex('outlet_purchases_outlet_status_index');
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn('confirmed_at');
        });
    }
};
