<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon, Tahap 4 -- pola sama persis dengan stok_opname_details.
     * TIDAK ada harga_satuan/nilai_fisik di sini (beda dari StokOpnameDetail) -- stok WIP
     * belum punya "harga jual" yang relevan dinilai dalam Rupiah seperti barang jadi,
     * jadi tidak dipaksakan.
     */
    public function up(): void
    {
        Schema::create('opname_potongan_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opname_potongan_id')->constrained('opname_potongans')->cascadeOnDelete();
            $table->foreignId('artikel_variant_id')->constrained('artikel_variants');
            $table->integer('stok_sistem');
            $table->integer('stok_fisik')->nullable();
            $table->integer('selisih')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('opname_potongan_details');
    }
};
