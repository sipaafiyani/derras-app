<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon -- hasil potong per ArtikelVariant (ukuran) untuk 1 sesi
     * Cutting Harian. jumlah_pcs DIISI MANUAL oleh operator (bukan dihitung dari jumlah
     * roll/rasio apa pun -- konsep "pcs per roll" sengaja dibuang total setelah dibahas,
     * karena di lapangan jumlah roll dan hasil pcs adalah 2 fakta independen yang
     * operator catat sendiri-sendiri sesuai kenyataan). Ini sumber "Stok Hasil Cutting"
     * (dihitung, bukan kolom -- pola sama seperti ArtikelVariant::sisa_stok/Bahan::sisa_stok).
     *
     * cascadeOnDelete pada cutting_harian_id -- sama alasannya dengan cutting_harian_bahans.
     */
    public function up(): void
    {
        Schema::create('cutting_harian_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cutting_harian_id')->constrained('cutting_harians')->cascadeOnDelete();
            $table->foreignId('artikel_variant_id')->constrained('artikel_variants');
            $table->integer('jumlah_pcs');
            $table->timestamps();
            // Nama index dikasih eksplisit (pendek) -- nama auto-generate Laravel untuk
            // kombinasi ini (65 karakter) melebihi batas identifier MySQL (64 karakter).
            $table->unique(['cutting_harian_id', 'artikel_variant_id'], 'cutting_harian_details_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cutting_harian_details');
    }
};
