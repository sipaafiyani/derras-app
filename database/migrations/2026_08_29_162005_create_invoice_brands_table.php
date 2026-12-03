<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Header tagihan multi-artikel dengan pembayaran parsial berbasis pcs -- sistem baru,
     * TERPISAH dari TagihanBrandRecord/tabel tagihan_brands lama (rekap periode dari
     * PengirimanDetail). Sengaja dinamai "InvoiceBrand" (bukan "TagihanBrand") supaya tidak
     * bentrok nama dengan sistem lama yang sudah ada (dikonfirmasi user).
     */
    public function up(): void
    {
        Schema::create('invoice_brands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained('brands');
            // Format INV/YYYY/MM/0001, di-generate otomatis di model event 'creating'
            // (lihat InvoiceBrand::generateNomorTagihan()) -- bukan input manual.
            $table->string('nomor_tagihan')->unique();
            $table->date('tanggal_tagihan');
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_brands');
    }
};
