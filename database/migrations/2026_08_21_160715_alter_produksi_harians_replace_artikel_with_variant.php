<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tanpa backfill -- masih tahap development, DB direset total lewat migrate:fresh
     * (dikonfirmasi user, tidak perlu strategi migrasi data lama). Pola ini beda dari
     * migration alter sebelumnya (mis. alter_pengirimans_replace_reseller_with_brand) yang
     * backfill data karena saat itu DB sudah dipakai dan datanya harus dipertahankan.
     */
    public function up(): void
    {
        Schema::table('produksi_harians', function (Blueprint $table) {
            $table->dropConstrainedForeignId('artikel_id');
            $table->foreignId('artikel_variant_id')
                ->after('pegawai_id')
                ->constrained('artikel_variants');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('produksi_harians', function (Blueprint $table) {
            $table->dropConstrainedForeignId('artikel_variant_id');
            $table->foreignId('artikel_id')
                ->after('pegawai_id')
                ->constrained('artikels');
        });
    }
};
