<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Kolom ini tidak ada di skema awal modul Bahan Baku (dikonfirmasi kosong -- 0 baris --
     * sebelum ditambahkan), dibutuhkan untuk status "stok menipis" di BahanResource.
     * Presisi 12,4 sama seperti bahans.jumlah/jumlah_pakai lain, supaya bisa dibandingkan
     * langsung dengan sisa_stok tanpa perlu casting.
     */
    public function up(): void
    {
        Schema::table('bahans', function (Blueprint $table) {
            $table->decimal('stok_minimum', 12, 4)->default(0)->after('satuan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bahans', function (Blueprint $table) {
            $table->dropColumn('stok_minimum');
        });
    }
};
