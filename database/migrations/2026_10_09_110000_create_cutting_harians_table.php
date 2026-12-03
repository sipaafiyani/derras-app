<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon -- header 1 sesi Cutting Harian. pesanan_id UNIK (bukan
     * nullable seperti pesanan_id di produksi_harians/produksi_eksternals): cutting SELALU
     * berdasarkan PO (dikonfirmasi user), dan 1 PO cuma boleh dipotong SEKALI (tuntas
     * sekaligus, bukan dicicil beberapa sesi) -- jadi relasinya 1:1 dengan Pesanan, bukan
     * 1 Pesanan boleh punya banyak baris CuttingHarian.
     *
     * Bahan & hasil potong per ukuran TIDAK ada di tabel ini -- ada di
     * cutting_harian_bahans & cutting_harian_details (migration terpisah setelah ini),
     * supaya 1 sesi cutting bisa mencakup >1 bahan (kasus warna kombinasi) dan >1 ukuran
     * sekaligus.
     *
     * upah_per_pcs_saat_itu & subtotal -- snapshot, pola sama persis dengan
     * produksi_harians (upah_jahit_per_pcs bisa berubah di masa depan, riwayat yang sudah
     * terjadi tidak boleh ikut berubah).
     */
    public function up(): void
    {
        Schema::create('cutting_harians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawais');
            $table->foreignId('pesanan_id')->unique()->constrained('pesanans');
            $table->date('tanggal');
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
        Schema::dropIfExists('cutting_harians');
    }
};
