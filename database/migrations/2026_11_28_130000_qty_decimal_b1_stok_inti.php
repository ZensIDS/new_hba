<?php

use App\Support\QtyColumnMigrator as Q;
use Illuminate\Database\Migrations\Migration;

/**
 * B1. Stok inti: stocks, owner_stocks, stock_pembelians, stock_movements, stock_adjustments, products.min_stock.
 * Tahap B (todolist_qty_desimal.md): qty INTEGER -> DECIMAL(12,3).
 * Backup database dulu sebelum menjalankan.
 */
return new class extends Migration
{
    private function columns(): array
    {
        return [
            Q::col('stocks', 'qty'),
            Q::col('stocks', 'qty_reserved', 'INT', true, '0'),
            Q::col('owner_stocks', 'qty', 'INT', false, '0'),
            Q::col('stock_pembelians', 'qty'),
            Q::col('stock_movements', 'qty_in', 'INT', false, '0'),
            Q::col('stock_movements', 'qty_out', 'INT', false, '0'),
            Q::col('stock_adjustments', 'quantity', 'DECIMAL(10,2)', false, '0'),
            Q::col('stock_adjustments', 'system_qty', 'DECIMAL(10,2)', true),
            Q::col('stock_adjustments', 'physical_qty', 'DECIMAL(10,2)', true),
            Q::col('products', 'min_stock', 'INT', false, '0'),
        ];
    }

    private function generated(): array
    {
        return [
            // kolom generated: dibuat ulang setelah qty & qty_reserved berubah
            Q::generated('stocks', 'qty_available', 'qty - qty_reserved'),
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
