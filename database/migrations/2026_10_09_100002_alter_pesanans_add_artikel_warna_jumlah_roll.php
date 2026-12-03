<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon -- PO dari brand selalu terikat ke 1 Artikel + 1 Warna
     * (dikonfirmasi user: kombinasi beberapa kain/warna dalam 1 PO yang sama tetap 1 Warna
     * di level ini, mis. "Hitam-Abu" sebagai entri Warna kombinasi tersendiri -- bahan
     * majemuknya ditangani lewat tabel pivot pesanan_bahans, bukan di sini).
     * jumlah_roll = perkiraan total roll kebutuhan PO ini secara keseluruhan (bukan per
     * bahan -- alokasi per bahan ada di pesanan_bahans.jumlah_roll, totalnya tidak boleh
     * melebihi angka ini, divalidasi di level aplikasi bukan constraint DB).
     *
     * Semua nullable -- PO lama yang sudah ada belum tentu punya data ini, tidak dipaksa
     * backfill retroaktif, dan PO yang belum masuk alur Cutting & Sablon tetap bisa dibuat
     * tanpa 3 field ini terisi.
     */
    public function up(): void
    {
        Schema::table('pesanans', function (Blueprint $table) {
            $table->foreignId('artikel_id')->nullable()->after('nomor_po_brand')->constrained('artikels');
            $table->foreignId('warna_id')->nullable()->after('artikel_id')->constrained('warnas');
            $table->integer('jumlah_roll')->nullable()->after('warna_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pesanans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('artikel_id');
            $table->dropConstrainedForeignId('warna_id');
            $table->dropColumn('jumlah_roll');
        });
    }
};
