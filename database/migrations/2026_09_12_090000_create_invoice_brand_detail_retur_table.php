<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Fitur Retur Barang: barang sudah dikirim + sudah di-invoice (InvoiceBrandDetail) tapi
     * BELUM dibayar sama sekali, lalu sebagian diretur -- qty yang diretur harus "kembali"
     * jadi sisa yang bisa ditagih ulang (lihat PengirimanDetail::getSisaBelumDitagihAttribute()
     * yang sudah disesuaikan untuk memperhitungkan ini).
     *
     * Tabel BERDIRI SENDIRI (CREATE TABLE murni, BUKAN ALTER) -- tidak menyentuh struktur
     * invoice_brand_details/invoice_brands/pengiriman_details yang sudah ada sama sekali,
     * qty_retur per baris InvoiceBrandDetail dihitung on-the-fly lewat SUM (accessor
     * InvoiceBrandDetail::getQtyReturAttribute()), sama seperti pola qty_dibayar
     * (PembayaranDetail) yang sudah ada -- bukan kolom running-total yang bisa
     * tidak-sinkron.
     *
     * invoice_brand_detail_id SENGAJA restrict on delete (default constrained(), bukan
     * cascadeOnDelete()) -- konsisten dengan pola invoice_brand_details.pengiriman_detail_id
     * yang juga RESTRICT: kalau sebuah InvoiceBrandDetail masih punya riwayat retur, baris
     * itu tidak boleh terhapus begitu saja ikut menghapus jejak returnya.
     *
     * created_by konsisten dengan pola Pembayaran::created_by (foreignId ke users, restrict
     * on delete, diisi otomatis dari auth()->id() di InvoiceBrandDetailRetur::booted()).
     */
    public function up(): void
    {
        Schema::create('invoice_brand_detail_retur', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_brand_detail_id')->constrained('invoice_brand_details')->restrictOnDelete();
            $table->integer('qty_retur');
            $table->date('tanggal_retur');
            $table->text('alasan')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_brand_detail_retur');
    }
};
