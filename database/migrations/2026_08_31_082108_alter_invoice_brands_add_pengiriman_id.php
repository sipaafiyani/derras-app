<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * pengiriman_id nullable -- InvoiceBrand LAMA dibuat manual (pilih artikel per baris,
     * tidak terikat 1 Pengiriman spesifik) tidak punya nilai ini, dibiarkan null (tidak
     * dipaksa backfill). unique(): begitu terisi, 1 Pengiriman cuma boleh jadi sumber 1
     * InvoiceBrand (mencegah tagihan dobel dari pengiriman yang sama).
     */
    public function up(): void
    {
        Schema::table('invoice_brands', function (Blueprint $table) {
            $table->unsignedBigInteger('pengiriman_id')->nullable()->unique()->after('brand_id');
            $table->foreign('pengiriman_id')->references('id')->on('pengirimans')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoice_brands', function (Blueprint $table) {
            $table->dropForeign(['pengiriman_id']);
            $table->dropColumn('pengiriman_id');
        });
    }
};
