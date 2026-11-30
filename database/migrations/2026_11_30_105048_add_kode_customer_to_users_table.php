<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('users', 'kode_customer')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('kode_customer', 20)->nullable()->after('no_telp');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('users', 'kode_customer')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('kode_customer');
            });
        }
    }
};