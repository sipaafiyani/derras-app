<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon -- tarif upah borongan per pcs untuk kedua tahap baru ini,
     * pola sama persis dengan upah_jahit_per_pcs yang sudah ada. Keduanya nullable: tidak
     * semua artikel lewat sablon (upah_sablon_per_pcs boleh kosong), dan artikel lama tidak
     * perlu diisi paksa retroaktif. TIDAK ada kolom flag "butuh_sablon" di sini secara
     * sengaja -- itu ditentukan kejadian nyata (ada/tidaknya SablonHarian), bukan properti
     * statis Artikel.
     */
    public function up(): void
    {
        Schema::table('artikels', function (Blueprint $table) {
            $table->decimal('upah_cutting_per_pcs', 12, 2)->nullable()->after('upah_jahit_per_pcs');
            $table->decimal('upah_sablon_per_pcs', 12, 2)->nullable()->after('upah_cutting_per_pcs');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artikels', function (Blueprint $table) {
            $table->dropColumn(['upah_cutting_per_pcs', 'upah_sablon_per_pcs']);
        });
    }
};
