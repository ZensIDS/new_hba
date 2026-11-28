<?php

use App\Support\QtyColumnMigrator as Q;
use Illuminate\Database\Migrations\Migration;

/**
 * B3. Pembelian: pembelian_products (qty, qty_diterima), refund_pembelian_items.
 * Tahap B (todolist_qty_desimal.md): qty INTEGER -> DECIMAL(12,3).
 * Backup database dulu sebelum menjalankan.
 */
return new class extends Migration
{
    private function columns(): array
    {
        return [
            Q::col('pembelian_products', 'qty'),
            Q::col('pembelian_products', 'qty_diterima', 'BIGINT', true, '0'),
            Q::col('refund_pembelian_items', 'qty'),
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
