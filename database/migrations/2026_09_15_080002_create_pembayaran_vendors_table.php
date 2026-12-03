<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Header transaksi pembayaran KE vendor -- paralel Pembayaran (ke brand). LEBIH
     * SEDERHANA dari Pembayaran (brand): cuma SATU target (invoice_vendor_id, tidak ada
     * konsep batch/tagihan_brand_id di sisi vendor sama sekali), jadi kolom/validasi
     * dual-target ala Pembayaran::booted() tidak relevan di sini.
     *
     * invoice_vendor_id SENGAJA restrict on delete (default constrained()) -- pola sama
     * dengan pembayarans.invoice_brand_id: InvoiceVendor yang masih punya riwayat
     * pembayaran tidak boleh terhapus begitu saja ikut menghapus jejak pembayarannya.
     *
     * mode default 'nominal' (bukan 'per_item' seperti Pembayaran brand) -- sesuai
     * permintaan user, pembayaran ke vendor di lapangan lebih sering berupa transfer nominal
     * langsung ketimbang dicicil per-artikel, tapi kedua mode tetap disediakan penuh untuk
     * konsistensi dengan pola Pembayaran (brand).
     */
    public function up(): void
    {
        Schema::create('pembayaran_vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_vendor_id')->constrained('invoice_vendors');
            $table->date('tanggal_bayar');
            $table->string('metode_bayar');
            $table->string('bukti_transfer')->nullable();
            $table->text('keterangan')->nullable();
            $table->string('mode')->default('nominal');
            $table->decimal('nominal_langsung', 12, 2)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pembayaran_vendors');
    }
};
