<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Draft/hold penjualan kasir. Sengaja TABEL TERPISAH dari penjualans: draft tidak punya nomor
        // invoice, tidak menyentuh stok, dan tidak pernah masuk laporan/dashboard/export penjualan.
        Schema::create('penjualan_drafts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('outlet_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->json('voucher_codes')->nullable();
            $table->string('note', 255)->nullable();
            $table->string('status', 20)->default('draft'); // draft | processed
            $table->unsignedBigInteger('penjualan_id')->nullable(); // terisi setelah jadi invoice
            $table->unsignedBigInteger('processed_by')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['outlet_id', 'status', 'created_by']);
        });

        Schema::create('penjualan_draft_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('penjualan_draft_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('qty', 12, 3);
            $table->timestamps();

            $table->foreign('penjualan_draft_id')->references('id')->on('penjualan_drafts')->cascadeOnDelete();
            $table->unique(['penjualan_draft_id', 'product_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('penjualan_draft_items');
        Schema::dropIfExists('penjualan_drafts');
    }
};
