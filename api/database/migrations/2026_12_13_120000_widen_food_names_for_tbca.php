<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Nomes e medidas da TBCA passam do limite pensado para a TACO. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('foods', function (Blueprint $table) {
            $table->string('name', 500)->change();
        });

        Schema::table('food_portions', function (Blueprint $table) {
            $table->string('label', 160)->change();
        });
    }

    public function down(): void
    {
        Schema::table('foods', function (Blueprint $table) {
            $table->string('name', 160)->change();
        });

        Schema::table('food_portions', function (Blueprint $table) {
            $table->string('label', 80)->change();
        });
    }
};
