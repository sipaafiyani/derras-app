<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Line item per ProduksiEksternal dalam satu InvoiceVendor. harga_satuan & subtotal
     * SENGAJA disimpan sebagai snapshot (dari produksi_eksternals.harga_beli_per_pcs_saat_itu
     * yang SUDAH JUGA snapshot dari SubkontraktorArtikelHarga -- dua lapis snapshot,
     * bukan diambil dinamis) -- pola sama dengan invoice_brand_details.harga_satuan.
     *
     * unique('produksi_eksternal_id') -- BEDA dari invoice_brand_details (yang boleh
     * mencicil satu pengiriman_detail ke beberapa InvoiceBrandDetail lintas invoice): satu
     * kiriman vendor (ProduksiEksternal) di sini HANYA BOLEH ditagih SEKALI lewat SATU
     * InvoiceVendorDetail, tidak ada konsep dicicil-tagih di sisi vendor -- constraint DB
     * ini mencegah 1 ProduksiEksternal masuk ke lebih dari 1 InvoiceVendorDetail, sebagai
     * jaring pengaman terakhir di belakang validasi proaktif di level bulk action (lihat
     * ProduksiEksternalsTable) & ProduksiEksternal::getSudahDitagihAttribute().
     *
     * produksi_eksternal_id & artikel_variant_id SENGAJA restrict on delete (default
     * constrained(), bukan cascadeOnDelete()) -- konsisten dengan pola invoice_brand_details
     * (pengiriman_detail_id/artikel_variant_id juga restrict): ProduksiEksternal/ArtikelVariant
     * yang masih tertagih tidak boleh terhapus begitu saja ikut menghapus jejak tagihannya.
     */
    public function up(): void
    {
        Schema::create('invoice_vendor_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_vendor_id')->constrained('invoice_vendors')->cascadeOnDelete();
            $table->foreignId('produksi_eksternal_id')->unique()->constrained('produksi_eksternals');
            $table->foreignId('artikel_variant_id')->constrained('artikel_variants');
            $table->integer('qty');
            $table->decimal('harga_satuan', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_vendor_details');
    }
};
