<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Baris penyesuaian yang di-generate otomatis oleh stok opname menunjuk balik ke
     * detail opname asalnya. Kalau kolom ini terisi:
     * - kategori-nya selalu "Koreksi Opname"
     * - tidak boleh diedit/dihapus langsung dari resource Penyesuaian Stok (harus lewat
     *   "Batalkan Opname")
     * cascadeOnDelete: kalau sesi opname (dan detailnya) dihapus, penyesuaian ikut hilang.
     */
    public function up(): void
    {
        Schema::table('penyesuaian_stoks', function (Blueprint $table) {
            $table->foreignId('stok_opname_detail_id')
                ->nullable()
                ->after('artikel_variant_id')
                ->constrained('stok_opname_details')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('penyesuaian_stoks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stok_opname_detail_id');
        });
    }
};
