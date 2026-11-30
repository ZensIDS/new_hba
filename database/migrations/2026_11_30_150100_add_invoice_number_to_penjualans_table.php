<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('penjualans', function (Blueprint $table) {
            // Nullable: nota lama tidak di-backfill (tampil memakai `code` lama).
            // Unique per outlet; NULL boleh banyak. Nota yang di-soft-delete tetap memegang nomornya.
            $table->string('invoice_number', 100)->nullable();
            $table->unique(['outlet_id', 'invoice_number'], 'penjualans_outlet_invoice_number_unique');
        });
    }

    public function down()
    {
        Schema::table('penjualans', function (Blueprint $table) {
            $table->dropUnique('penjualans_outlet_invoice_number_unique');
            $table->dropColumn('invoice_number');
        });
    }
};
