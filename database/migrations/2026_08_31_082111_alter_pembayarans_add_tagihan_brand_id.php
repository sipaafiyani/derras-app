<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * tagihan_brand_id nullable -- Pembayaran LAMA tetap mengacu ke invoice_brand_id
     * (kolom lama, TIDAK disentuh/dihapus di sini). Kolom baru ini dipakai Pembayaran yang
     * dibuat di level TagihanBrandRecord (batch beberapa invoice sekaligus), bukan per
     * InvoiceBrand tunggal.
     */
    public function up(): void
    {
        Schema::table('pembayarans', function (Blueprint $table) {
            $table->unsignedBigInteger('tagihan_brand_id')->nullable()->after('invoice_brand_id');
            $table->foreign('tagihan_brand_id')
                ->references('id')->on('tagihan_brands')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pembayarans', function (Blueprint $table) {
            $table->dropForeign(['tagihan_brand_id']);
            $table->dropColumn('tagihan_brand_id');
        });
    }
};
