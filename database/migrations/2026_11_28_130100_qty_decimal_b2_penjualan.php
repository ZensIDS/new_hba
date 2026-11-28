<?php

use App\Support\QtyColumnMigrator as Q;
use Illuminate\Database\Migrations\Migration;

/**
 * B2. Penjualan: penjualan_items, user_cart, user_wishlist, refund_items, refund_penjualan_items, nota_fiktif_items.
 * Tahap B (todolist_qty_desimal.md): qty INTEGER -> DECIMAL(12,3).
 * Backup database dulu sebelum menjalankan.
 */
return new class extends Migration
{
    private function columns(): array
    {
        return [
            Q::col('penjualan_items', 'qty'),
            Q::col('user_cart', 'qty', 'INT UNSIGNED'),
            Q::col('user_wishlist', 'qty', 'INT UNSIGNED'),
            Q::col('refund_items', 'qty'),
            Q::col('refund_penjualan_items', 'qty', 'INT UNSIGNED', true),
            Q::col('nota_fiktif_items', 'qty', 'DECIMAL(12,2)', false, '1'),
        ];
    }

    private function generated(): array
    {
        return [
            // (tidak ada)
        ];
    }

    public function up(): void
    {
        Q::up($this->columns(), $this->generated());
    }

    public function down(): void
    {
        Q::down($this->columns(), $this->generated());
    }
};
