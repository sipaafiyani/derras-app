<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Alokasi Mode Per Item PembayaranVendor -- paralel PembayaranDetail (brand). nominal
     * SENGAJA disimpan (bukan dihitung dinamis dari qty x harga_satuan saat ditampilkan) --
     * pola sama dengan pembayaran_details.nominal_dibayar, selalu di-derive SEKALI di
     * PembayaranVendorDetail::booted() (creating) dari qty x InvoiceVendorDetail.harga_satuan
     * lalu immutable setelah tersimpan.
     *
     * invoice_vendor_detail_id SENGAJA restrict on delete (default constrained()) -- pola
     * sama dengan pembayaran_details.invoice_brand_detail_id.
     */
    public function up(): void
    {
        Schema::create('pembayaran_vendor_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pembayaran_vendor_id')->constrained('pembayaran_vendors')->cascadeOnDelete();
            $table->foreignId('invoice_vendor_detail_id')->constrained('invoice_vendor_details');
            $table->integer('qty');
            $table->decimal('nominal', 12, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pembayaran_vendor_details');
    }
};
