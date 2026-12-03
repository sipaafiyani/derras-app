<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Header transaksi pembayaran. SENGAJA tidak ada kolom nominal_total statis -- total
     * selalu dihitung on-the-fly dari SUM(pembayaran_details.nominal_dibayar) lewat accessor
     * Pembayaran::getTotalNominalAttribute(), supaya tidak ada 2 sumber kebenaran yang bisa
     * saling tidak sinkron.
     *
     * invoice_brand_id SENGAJA restrict on delete (default constrained(), bukan
     * cascadeOnDelete()) -- kalau sebuah InvoiceBrand masih punya riwayat pembayaran,
     * InvoiceBrand itu tidak boleh terhapus begitu saja ikut menghapus jejak pembayarannya
     * (lihat guard InvoiceBrand::alasanTidakBisaDihapus()).
     */
    public function up(): void
    {
        Schema::create('pembayarans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_brand_id')->constrained('invoice_brands');
            $table->date('tanggal_bayar');
            $table->string('metode_bayar');
            $table->string('bukti_transfer')->nullable();
            $table->text('keterangan')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pembayarans');
    }
};
