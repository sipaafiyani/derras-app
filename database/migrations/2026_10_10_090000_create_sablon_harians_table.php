<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon -- beda dari cutting_harians (yang berbasis PO & bisa
     * mencakup banyak ukuran sekaligus), sablon_harians per ArtikelVariant langsung,
     * karena di tahap ini stok sudah terpecah per ukuran (lewat cutting_harian_details).
     * Mengurangi Stok Hasil Cutting, menambah Stok Hasil Sablon -- kedua-duanya dihitung,
     * bukan kolom (lihat ArtikelVariant::getSisaStokHasilCuttingAttribute()/
     * getSisaStokHasilSablonAttribute()).
     *
     * upah_per_pcs_saat_itu & subtotal -- snapshot, pola sama persis dengan
     * produksi_harians/cutting_harians.
     */
    public function up(): void
    {
        Schema::create('sablon_harians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawais');
            $table->foreignId('artikel_variant_id')->constrained('artikel_variants');
            $table->date('tanggal');
            $table->integer('jumlah_pcs');
            $table->decimal('upah_per_pcs_saat_itu', 12, 2)->default(0);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sablon_harians');
    }
};
