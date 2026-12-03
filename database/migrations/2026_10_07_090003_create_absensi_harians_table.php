<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Satu baris = 1 pegawai harian HADIR di 1 tanggal tertentu -- kehadiran dicatat lewat
     * ADA/TIDAK-ADA baris (bukan kolom boolean `hadir` di tabel lain), supaya menghapus
     * kehadiran = DELETE baris ini, bukan UPDATE ->hadir=false (lebih simpel dicocokkan
     * dengan hari_hadir = COUNT(*) di CatatanGajianHarian::hitungUntuk()).
     *
     * unique(pegawai_id, tanggal) -- 1 pegawai tidak mungkin "hadir dua kali" di tanggal
     * yang sama; checkbox di UI Absensi Harian murni toggle ada/tidaknya baris ini.
     *
     * catatan_gajian_harian_id NULLABLE -- NULL selama minggu BELUM final (baris masih
     * boleh ditoggle bebas); diisi otomatis oleh CatatanGajianHarian::finalisasiMinggu()
     * saat minggu tersebut difinalisasi, menandai baris itu LOCKED (tidak boleh
     * diubah/dihapus lagi lewat toggle UI maupun lewat model, lihat guard di
     * AbsensiHarian::booted()) -- satu kolom ini dipakai SEKALIGUS sebagai flag "minggu ini
     * sudah final" per baris, tidak perlu query balik ke catatan_gajian_harians.status.
     */
    public function up(): void
    {
        Schema::create('absensi_harians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawais');
            $table->date('tanggal');
            $table->foreignId('catatan_gajian_harian_id')->nullable()->constrained('catatan_gajian_harians');
            $table->timestamps();

            $table->unique(['pegawai_id', 'tanggal']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('absensi_harians');
    }
};
