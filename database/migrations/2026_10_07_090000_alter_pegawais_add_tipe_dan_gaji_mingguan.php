<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Fitur "Absensi Harian" -- membedakan pegawai BORONGAN (upah per pcs, sudah ada sejak
     * awal lewat produksi_harians/target_produksis) dari pegawai HARIAN (gaji mingguan
     * flat, dipotong kalau absen -- mekanisme baru). `tipe` default 'borongan' supaya
     * SELURUH 46 pegawai lama otomatis tetap berperilaku seperti sebelumnya tanpa migrasi
     * data manual apa pun -- hanya pegawai yang SENGAJA ditandai 'harian' lewat halaman
     * "Pengaturan Gaji" yang masuk ke alur Absensi Harian/Kasbon yang baru.
     *
     * `tipe` string biasa (BUKAN DB enum) -- konsisten dengan konvensi project ini (lihat
     * catatan yang sama di migration hutang_bahan_baku_transaksi.jenis).
     *
     * `gaji_mingguan` nullable (bukan default 0) -- kolom ini TIDAK RELEVAN untuk pegawai
     * borongan (upahnya dihitung dari ProduksiHarian, bukan dari sini), NULL dengan jelas
     * berarti "belum/tidak diatur", beda makna dari "0" yang bisa disalahartikan sebagai
     * gaji mingguan sungguhan sebesar nol rupiah.
     */
    public function up(): void
    {
        Schema::table('pegawais', function (Blueprint $table) {
            $table->string('tipe')->default('borongan')->after('status');
            $table->decimal('gaji_mingguan', 15, 2)->nullable()->after('tipe');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pegawais', function (Blueprint $table) {
            $table->dropColumn(['tipe', 'gaji_mingguan']);
        });
    }
};
