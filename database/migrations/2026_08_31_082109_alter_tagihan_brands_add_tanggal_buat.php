<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * tagihan_brands (model App\Models\TagihanBrandRecord) di-REPURPOSE untuk juga menampung
     * baris baru bergaya "batch invoice" (lihat create_tagihan_brand_invoices_table) --
     * SENGAJA tetap 1 tabel yang sama (keputusan eksplisit), bukan tabel terpisah. Baris LAMA
     * (rekap periode dari App\Filament\Pages\TagihanBrand, WAJIB punya tanggal_mulai/selesai)
     * tetap punya tanggal_buat = NULL selamanya -- kolom ini cuma dipakai baris BARU (batch
     * invoice, tidak punya rentang tanggal_mulai/selesai). Baris lama TIDAK pernah dibackfill,
     * dan kolom lama (total_tagihan, status) TIDAK disentuh sama sekali oleh migration ini.
     */
    public function up(): void
    {
        Schema::table('tagihan_brands', function (Blueprint $table) {
            $table->date('tanggal_buat')->nullable()->after('brand_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tagihan_brands', function (Blueprint $table) {
            $table->dropColumn('tanggal_buat');
        });
    }
};
