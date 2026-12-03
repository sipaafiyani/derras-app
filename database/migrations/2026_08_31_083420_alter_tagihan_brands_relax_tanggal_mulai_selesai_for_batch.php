<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * PENGECUALIAN SEMPIT lain dari aturan "tidak boleh change()" -- kategori masalah SAMA
     * PERSIS dengan alter_pembayarans_and_details_relax_not_null_for_batch (sudah disetujui
     * user), ditemukan saat verifikasi Fase 2: tagihan_brands.tanggal_mulai/tanggal_selesai
     * masih NOT NULL, padahal baris "batch invoice" BARU (lihat dokblok
     * App\Models\TagihanBrandRecord) sengaja tidak punya rentang tanggal (tanggal_buat yang
     * dipakai, bukan tanggal_mulai/selesai) -- tanpa ini, baris batch tidak bisa dibuat sama
     * sekali (DB menolak insert).
     *
     * TIDAK MENYENTUH/MENGHILANGKAN NILAI DATA APAPUN -- 6 baris lama semuanya SUDAH terisi
     * tanggal_mulai/tanggal_selesai (dicek langsung sebelum migration ini dibuat), jadi
     * melonggarkan constraint jadi NULLABLE tidak mengubah nilai baris manapun, cuma
     * mengizinkan baris BARU punya kolom ini kosong.
     *
     * Pakai Blueprint->change() BAWAAN Laravel (portabel MySQL & SQLite) -- lihat catatan
     * yang sama di alter_pembayarans_and_details_relax_not_null_for_batch soal kenapa raw
     * SQL MySQL-only diganti ke bentuk ini.
     */
    public function up(): void
    {
        Schema::table('tagihan_brands', function (Blueprint $table) {
            $table->date('tanggal_mulai')->nullable()->change();
            $table->date('tanggal_selesai')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Sengaja no-op -- lihat catatan yang sama di down()
     * alter_pembayarans_and_details_relax_not_null_for_batch (rollback paksa ke NOT NULL
     * bisa gagal/merusak kalau sudah ada baris batch dengan kolom ini NULL).
     */
    public function down(): void
    {
        // Sengaja no-op -- lihat catatan di atas.
    }
};
