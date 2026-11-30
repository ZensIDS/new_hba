<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('outlets', function (Blueprint $table) {
            // Default = format lama, supaya outlet yang belum diatur tidak berubah tampilannya.
            $table->string('invoice_template', 100)->default('INV/{OUTLET}/{CUST}/{BLN_ROMAWI}/{TAHUN}/{URUT:3}');
            $table->tinyInteger('invoice_date_offset')->default(0);
            $table->string('invoice_reset', 10)->default('monthly'); // never|monthly|yearly|daily
            $table->unsignedInteger('invoice_seq_start')->default(1);
            $table->string('kode_outlet', 20)->nullable();
            $table->string('print_date_format', 20)->default('d/m/Y');
            $table->tinyInteger('print_invoice_date_offset')->default(0);
            $table->tinyInteger('print_ship_date_offset')->default(0);
        });
    }

    public function down()
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropColumn([
                'invoice_template', 'invoice_date_offset', 'invoice_reset', 'invoice_seq_start',
                'kode_outlet', 'print_date_format', 'print_invoice_date_offset', 'print_ship_date_offset',
            ]);
        });
    }
};
