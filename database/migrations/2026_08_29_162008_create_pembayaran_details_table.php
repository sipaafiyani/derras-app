<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Alokasi satu transaksi pembayaran ke satu baris invoice_brand_details tertentu.
     * nominal_dibayar SENGAJA disimpan (bukan dihitung on-the-fly saat dibaca) sebagai
     * snapshot qty_dibayar x harga_satuan PADA SAAT baris ini dibuat -- immutable
     * setelahnya (lihat PembayaranDetail::booted(), nominal_dibayar dihitung otomatis di
     * model event 'creating', tidak pernah diinput manual).
     *
     * invoice_brand_detail_id SENGAJA restrict on delete (default constrained()) -- baris
     * tagihan yang sudah punya riwayat pembayaran tidak boleh terhapus begitu saja
     * (lihat guard InvoiceBrandDetail::alasanTidakBisaDihapus()).
     */
    public function up(): void
    {
        Schema::create('pembayaran_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pembayaran_id')->constrained('pembayarans')->cascadeOnDelete();
            $table->foreignId('invoice_brand_detail_id')->constrained('invoice_brand_details');
            $table->integer('qty_dibayar');
            $table->decimal('nominal_dibayar', 15, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pembayaran_details');
    }
};
