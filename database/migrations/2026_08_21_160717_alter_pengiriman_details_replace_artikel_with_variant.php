<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Tanpa backfill -- lihat catatan di
     * alter_produksi_harians_replace_artikel_with_variant.
     */
    public function up(): void
    {
        Schema::table('pengiriman_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('artikel_id');
            $table->foreignId('artikel_variant_id')
                ->after('pesanan_detail_id')
                ->constrained('artikel_variants');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pengiriman_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('artikel_variant_id');
            $table->foreignId('artikel_id')
                ->after('pesanan_detail_id')
                ->constrained('artikels');
        });
    }
};
