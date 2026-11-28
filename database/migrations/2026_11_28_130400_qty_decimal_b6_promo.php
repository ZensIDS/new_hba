<?php

use App\Support\QtyColumnMigrator as Q;
use Illuminate\Database\Migrations\Migration;

/**
 * B6. Promo: promotions (max/quota/used), promotion_products, promotion_applications, promotion_bonuses.
 * Tahap B (todolist_qty_desimal.md): qty INTEGER -> DECIMAL(12,3).
 * Backup database dulu sebelum menjalankan.
 */
return new class extends Migration
{
    private function columns(): array
    {
        return [
            Q::col('promotions', 'max_qty', 'INT UNSIGNED', true),
            Q::col('promotions', 'quota_qty', 'INT UNSIGNED', true),
            Q::col('promotions', 'used_qty', 'INT UNSIGNED', false, '0'),
            Q::col('promotion_products', 'required_qty', 'DECIMAL(10,2)', false, '1'),
            Q::col('promotion_applications', 'quantity', 'DECIMAL(15,2)', false, '0', 15),
            Q::col('promotion_bonuses', 'qty', 'INT UNSIGNED', false, '1'),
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
