<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('artikels', function (Blueprint $table) {
            $table->string('warna')->nullable()->after('nama_artikel');
        });

        // Backfill placeholder untuk baris lama (kalau ada) supaya kolom bisa dibuat NOT NULL
        // -- kode_artikel yang lama tidak relevan untuk mengisi warna, jadi cuma placeholder.
        DB::table('artikels')->whereNull('warna')->update(['warna' => '-']);

        Schema::table('artikels', function (Blueprint $table) {
            $table->string('warna')->nullable(false)->change();

            // Dibuat SEBELUM unique index lama dihapus: kolom brand_id (foreign key) selalu
            // butuh minimal satu index yang meng-cover-nya, dan unique(brand_id, kode_artikel)
            // lama adalah satu-satunya index yang meng-cover brand_id saat ini (lihat catatan
            // yang sama di migration alter_pengirimans_replace_reseller_with_brand).
            $table->index('brand_id');
        });

        Schema::table('artikels', function (Blueprint $table) {
            $table->dropUnique(['brand_id', 'kode_artikel']);
            $table->dropColumn('kode_artikel');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Catatan: kode_artikel dikembalikan sebagai kolom nullable tanpa backfill data --
     * nilai kode_artikel lama sudah dibuang permanen di up() dan tidak bisa dipulihkan.
     */
    public function down(): void
    {
        Schema::table('artikels', function (Blueprint $table) {
            $table->string('kode_artikel')->nullable()->after('brand_id');
        });

        Schema::table('artikels', function (Blueprint $table) {
            $table->unique(['brand_id', 'kode_artikel']);
        });

        Schema::table('artikels', function (Blueprint $table) {
            $table->dropIndex(['brand_id']);
            $table->dropColumn('warna');
        });
    }
};
