<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Snapshot HASIL finalisasi gajian mingguan 1 pegawai harian untuk 1 rentang Minggu-
     * Sabtu. Dibuat SEBELUM kasbon_transaksis/absensi_harians (meski secara konsep snapshot
     * ini "hasil akhir" dari keduanya) karena kedua tabel itu punya FK NULLABLE balik ke
     * sini (catatan_gajian_harian_id) -- tabel yang DIRUJUK harus ada dulu di MySQL.
     *
     * Kolom gaji_mingguan/hari_hadir/gaji_kotor/potongan_kasbon/sisa_kasbon/gaji_bersih
     * SEMUA disimpan sebagai SNAPSHOT (bukan dihitung ulang live dari pegawais.gaji_mingguan
     * + kasbon_transaksis saat ditampilkan) -- SENGAJA, ini satu-satunya pengecualian dari
     * prinsip "single source of truth selalu dihitung" yang dipegang project ini di
     * modul lain (stok, hutang bahan baku), karena requirement eksplisit: "Perubahan
     * gaji_mingguan pegawai di masa depan TIDAK mengubah retroaktif gaji_bersih yang sudah
     * final" dan "minggu yang sudah final datanya immutable". Snapshot adalah SATU-SATUNYA
     * cara memenuhi requirement itu -- begitu status = 'final', baris ini adalah fakta
     * historis yang dibekukan, bukan proyeksi dari keadaan pegawai saat ini.
     *
     * unique(pegawai_id, tanggal_mulai) -- tidak mungkin ada 2 catatan untuk pegawai yang
     * sama di minggu yang sama (tanggal_mulai = Minggu sebagai titik awal minggu selalu
     * sama untuk 1 minggu kalender yang sama, lihat CatatanGajianHarian::hitungUntuk()).
     */
    public function up(): void
    {
        Schema::create('catatan_gajian_harians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawais');
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->decimal('gaji_mingguan', 15, 2);
            $table->unsignedTinyInteger('hari_hadir');
            $table->decimal('gaji_kotor', 15, 2);
            $table->decimal('potongan_kasbon', 15, 2);
            $table->decimal('sisa_kasbon', 15, 2);
            $table->decimal('gaji_bersih', 15, 2);
            $table->string('status')->default('final');
            $table->date('tanggal_bayar')->nullable();
            $table->timestamps();

            $table->unique(['pegawai_id', 'tanggal_mulai']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catatan_gajian_harians');
    }
};
