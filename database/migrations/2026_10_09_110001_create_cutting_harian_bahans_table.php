<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon -- realisasi roll yang BENAR-BENAR dipakai per bahan dalam 1
     * sesi Cutting Harian (beda dari pesanan_bahans.jumlah_roll yang cuma alokasi
     * RENCANA). Inilah yang mengurangi Bahan::sisa_stok -- sumber keluar baru di samping
     * pembelian_bahans/pemakaian_bahan_harians yang sudah ada.
     *
     * cascadeOnDelete pada cutting_harian_id -- baris ini murni detail milik sesi
     * cutting-nya, tidak py makna berdiri sendiri kalau header-nya dihapus.
     */
    public function up(): void
    {
        Schema::create('cutting_harian_bahans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cutting_harian_id')->constrained('cutting_harians')->cascadeOnDelete();
            $table->foreignId('bahan_id')->constrained('bahans');
            $table->integer('jumlah_roll');
            $table->timestamps();
            $table->unique(['cutting_harian_id', 'bahan_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cutting_harian_bahans');
    }
};
