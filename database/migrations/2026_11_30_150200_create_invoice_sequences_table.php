<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('outlet_id');
            $table->string('period_key', 20); // all | 2026 | 2026-12 | 2026-12-01
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['outlet_id', 'period_key']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('invoice_sequences');
    }
};
