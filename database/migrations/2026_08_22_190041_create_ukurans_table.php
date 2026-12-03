<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * TIDAK dikunci ke S/M/L/XL -- bebas ditambah admin nanti (XS, XXL, dst) lewat CRUD
     * Ukuran (tahap Filament selanjutnya), jadi nama_ukuran cuma string unique biasa, tanpa
     * enum/daftar nilai valid yang dibatasi.
     */
    public function up(): void
    {
        Schema::create('ukurans', function (Blueprint $table) {
            $table->id();
            $table->string('nama_ukuran')->unique();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ukurans');
    }
};
