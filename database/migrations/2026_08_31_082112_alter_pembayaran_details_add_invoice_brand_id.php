<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * invoice_brand_id nullable -- PembayaranDetail LAMA tetap mengacu ke
     * invoice_brand_detail_id (kolom lama, per-artikel, TIDAK disentuh/dihapus di sini).
     * Kolom baru ini dipakai utk mode per_item BARU yang alokasinya per-invoice (dalam
     * konteks TagihanBrandRecord/Pembayaran batch), bukan per-baris-artikel.
     */
    public function up(): void
    {
        Schema::table('pembayaran_details', function (Blueprint $table) {
            $table->unsignedBigInteger('invoice_brand_id')->nullable()->after('invoice_brand_detail_id');
            $table->foreign('invoice_brand_id')
                ->references('id')->on('invoice_brands')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pembayaran_details', function (Blueprint $table) {
            $table->dropForeign(['invoice_brand_id']);
            $table->dropColumn('invoice_brand_id');
        });
    }
};
