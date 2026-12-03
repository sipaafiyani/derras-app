<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * nomor_kwitansi PERSISTED (bukan dihitung on-the-fly saat print) -- generate SEKALI di
     * model event 'creating' (lihat Pembayaran::generateNomorKwitansi(), pola persis sama
     * dengan InvoiceBrand::generateNomorTagihan()), supaya nomor kwitansi yang sudah pernah
     * dicetak TIDAK BERUBAH kalau dicetak ulang, dan tidak bentrok/lompat kalau ada
     * Pembayaran lain dibuat/dihapus di antara waktu cetak. Tabel masih kosong (fitur baru),
     * jadi aman ditambah non-nullable + unique langsung tanpa backfill.
     */
    public function up(): void
    {
        Schema::table('pembayarans', function (Blueprint $table) {
            $table->string('nomor_kwitansi')->after('invoice_brand_id')->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pembayarans', function (Blueprint $table) {
            $table->dropColumn('nomor_kwitansi');
        });
    }
};
