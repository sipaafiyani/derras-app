<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon -- pembeda ROLE KERJA (jahit/cutting/sablon), terpisah total
     * dari `tipe` yang sudah ada (itu murni cara bayar: borongan/harian, lihat migration
     * alter_pegawais_add_tipe_dan_gaji_mingguan). Default 'jahit' supaya SELURUH pegawai
     * existing otomatis tetap berperilaku seperti sebelumnya (satu-satunya role yang sudah
     * dipakai sejak awal lewat ProduksiHarian/TargetProduksi) tanpa perlu diisi manual satu
     * per satu.
     */
    public function up(): void
    {
        Schema::table('pegawais', function (Blueprint $table) {
            $table->string('role_kerja')->default('jahit')->after('tipe');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pegawais', function (Blueprint $table) {
            $table->dropColumn('role_kerja');
        });
    }
};
