<?php

use App\Support\QtyColumnMigrator as Q;
use Illuminate\Database\Migrations\Migration;

/**
 * B4. Gudang & distribusi: delivery_order_items, picking_list_items, request_order_items, request_order_notes, outlet_purchase_items.
 * Tahap B (todolist_qty_desimal.md): qty INTEGER -> DECIMAL(12,3).
 * Backup database dulu sebelum menjalankan.
 */
return new class extends Migration
{
    private function columns(): array
    {
        return [
            Q::col('delivery_order_items', 'qty', 'INT', true),
            Q::col('delivery_order_items', 'qty_sent', 'INT', true, '0'),
            Q::col('picking_list_items', 'qty_to_pick', 'INT', true),
            Q::col('picking_list_items', 'qty_picked', 'INT', true, '0'),
            Q::col('request_order_items', 'qty_requested', 'INT', true),
            Q::col('request_order_items', 'qty_approved', 'INT', true, '0'),
            Q::col('request_order_notes', 'qty', 'INT', false, '0'),
            Q::col('outlet_purchase_items', 'qty'),
        ];
    }

    private function generated(): array
    {
        return [
            // kolom generated: dibuat ulang setelah qty_requested & qty_approved berubah
            Q::generated('request_order_items', 'qty_difference', 'qty_requested - qty_approved'),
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
