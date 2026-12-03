<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Warna & ukuran pindah dari string bebas jadi foreign key ke master data (warnas/
     * ukurans) -- lihat create_warnas_table & create_ukurans_table. Tanpa backfill (masih
     * tahap development, DB direset total lewat migrate:fresh, sama seperti pola migration
     * alter sebelumnya di perubahan Artikel Variant).
     *
     * unique index lama (artikel_id, warna, ukuran) WAJIB di-drop dulu sebelum kolom warna/
     * ukuran-nya di-drop -- MySQL menolak drop kolom yang masih jadi bagian dari index.
     *
     * TAPI index itu ternyata SATU-SATUNYA index yang meng-cover kolom artikel_id (dipakai
     * MySQL untuk memenuhi FK constraint artikel_id->artikels.id) -- constrained() di
     * migration create_artikel_variants_table tidak membuat index tunggal terpisah karena
     * saat itu unique index composite sudah meng-cover artikel_id sebagai leftmost-prefix.
     * Drop index itu langsung akan gagal (SQLSTATE 1553, "needed in a foreign key
     * constraint"), jadi index tunggal pengganti WAJIB dibuat DULU sebelum drop unique lama
     * (pola yang sama seperti migration alter lain di project ini yang kena masalah serupa).
     */
    public function up(): void
    {
        Schema::table('artikel_variants', function (Blueprint $table) {
            $table->index('artikel_id');
        });

        Schema::table('artikel_variants', function (Blueprint $table) {
            $table->dropUnique(['artikel_id', 'warna', 'ukuran']);
            $table->dropColumn(['warna', 'ukuran']);
        });

        Schema::table('artikel_variants', function (Blueprint $table) {
            $table->foreignId('warna_id')->after('artikel_id')->constrained('warnas');
            $table->foreignId('ukuran_id')->after('warna_id')->constrained('ukurans');
            $table->unique(['artikel_id', 'warna_id', 'ukuran_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artikel_variants', function (Blueprint $table) {
            $table->dropUnique(['artikel_id', 'warna_id', 'ukuran_id']);
            $table->dropConstrainedForeignId('warna_id');
            $table->dropConstrainedForeignId('ukuran_id');
        });

        Schema::table('artikel_variants', function (Blueprint $table) {
            $table->string('warna')->after('artikel_id');
            $table->string('ukuran')->after('warna');
            $table->unique(['artikel_id', 'warna', 'ukuran']);
        });
    }
};
