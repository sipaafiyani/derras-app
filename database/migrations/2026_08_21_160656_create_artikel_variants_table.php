<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Ukuran (S/M/L/XL) sengaja string biasa (bukan DB enum) -- nilai valid dibatasi di
     * level aplikasi (Artikel::tambahWarna()), sama seperti pola status di
     * Pegawai/TagihanBrandRecord/TargetProduksi.
     */
    public function up(): void
    {
        Schema::create('artikel_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artikel_id')->constrained('artikels');
            $table->string('warna');
            $table->string('ukuran');
            $table->timestamps();
            $table->unique(['artikel_id', 'warna', 'ukuran']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('artikel_variants');
    }
};
