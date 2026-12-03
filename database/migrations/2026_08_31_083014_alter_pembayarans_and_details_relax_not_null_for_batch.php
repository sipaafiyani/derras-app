<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * PENGECUALIAN SEMPIT dari aturan "tidak boleh change() pada kolom yang sudah ada" --
     * disetujui eksplisit oleh user (lihat laporan Fase 2) setelah ditemukan bahwa
     * pembayarans.invoice_brand_id & pembayaran_details.invoice_brand_detail_id masih
     * NOT NULL, yang menghalangi Pembayaran/PembayaranDetail level-BATCH (pakai
     * tagihan_brand_id / invoice_brand_id baru) dibuat sama sekali -- DB menolak insert-nya.
     *
     * INI TIDAK MENYENTUH/MENGHILANGKAN NILAI DATA APAPUN -- melonggarkan constraint NOT
     * NULL jadi NULLABLE tidak pernah mengubah baris yang sudah ada (baris lama tetap
     * terisi persis seperti sebelumnya, cuma sekarang boleh juga ada baris BARU dengan
     * kolom itu kosong).
     *
     * Pakai Blueprint->change() BAWAAN Laravel (BUKAN raw SQL MySQL-only) -- Laravel 11+
     * sudah native (tidak butuh doctrine/dbal) dan portabel lintas driver (MySQL utk
     * dev/production, SQLite utk test suite -- lihat phpunit.xml). Percobaan pertama pakai
     * DB::statement('ALTER TABLE ... MODIFY ...') gagal total di test suite (SQLite tidak
     * kenal sintaks MODIFY), makanya diganti ke bentuk portabel ini.
     */
    public function up(): void
    {
        Schema::table('pembayarans', function (Blueprint $table) {
            $table->unsignedBigInteger('invoice_brand_id')->nullable()->change();
        });

        Schema::table('pembayaran_details', function (Blueprint $table) {
            $table->unsignedBigInteger('invoice_brand_detail_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * TIDAK dikembalikan ke NOT NULL secara otomatis di down() -- kalau di titik rollback
     * nanti sudah ada baris BARU (level-batch) yang kolom ini-nya NULL, rollback paksa ke
     * NOT NULL akan gagal/merusak data. Sengaja dibiarkan nullable saat down() juga (no-op),
     * aman di kedua arah.
     */
    public function down(): void
    {
        // Sengaja no-op -- lihat catatan di atas.
    }
};
