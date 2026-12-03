<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kode pegawai resmi (mis. dari kartu absen manual) -- solusi utama pembeda pegawai
     * dengan nama mirip/pendek (lihat kasus hendi/nandi/nendi di laporan investigasi data
     * Pegawai). Nullable karena 46 pegawai existing belum punya kode ini saat migration
     * ini jalan -- tidak bisa langsung NOT NULL tanpa backfill.
     *
     * unique() di MySQL aman dipakai bareng nullable: MySQL TIDAK menganggap 2 baris
     * dengan kode_pegawai NULL sebagai bentrok satu sama lain (beda dari NOT NULL
     * constraint) -- jadi banyak baris NULL sekaligus tetap lolos unique index, cuma
     * NILAI YANG SAMA (non-null) yang ditolak.
     */
    public function up(): void
    {
        Schema::table('pegawais', function (Blueprint $table) {
            $table->string('kode_pegawai')->nullable()->unique()->after('nama');
        });
    }

    public function down(): void
    {
        Schema::table('pegawais', function (Blueprint $table) {
            $table->dropUnique(['kode_pegawai']);
            $table->dropColumn('kode_pegawai');
        });
    }
};
