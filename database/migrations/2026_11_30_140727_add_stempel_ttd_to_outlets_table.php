<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->string('stempel_ttd')->nullable()->after('logo');
        });
    }

    public function down()
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropColumn('stempel_ttd');
        });
    }
};