<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Warna & size sekarang dilacak per baris di artikel_variants (lihat
     * create_artikel_variants_table), bukan lagi satu nilai tunggal per Artikel -- satu
     * Artikel bisa punya banyak warna sekaligus lewat variant-nya. Kolom ini jadi ambigu/
     * redundan di level Artikel dan dihapus (dikonfirmasi user, bukan backfill karena
     * migrate:fresh).
     */
    public function up(): void
    {
        Schema::table('artikels', function (Blueprint $table) {
            $table->dropColumn(['warna', 'size']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artikels', function (Blueprint $table) {
            $table->string('warna')->after('nama_artikel');
            $table->string('size')->after('warna');
        });
    }
};
