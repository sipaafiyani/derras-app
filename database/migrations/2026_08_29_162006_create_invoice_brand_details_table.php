<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Line item per artikel dalam satu InvoiceBrand. harga_satuan SENGAJA disimpan sebagai
     * snapshot (bukan ambil dinamis dari Artikel::harga_jual_per_pcs) -- supaya tagihan yang
     * sudah dibuat tidak ikut berubah retroaktif kalau harga master artikel diubah belakangan,
     * sama seperti pola snapshot harga yang sudah dipakai di
     * ProduksiHarian/ProduksiEksternal/PengirimanDetail.
     */
    public function up(): void
    {
        Schema::create('invoice_brand_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_brand_id')->constrained('invoice_brands')->cascadeOnDelete();
            $table->foreignId('artikel_variant_id')->constrained('artikel_variants');
            $table->integer('qty');
            $table->decimal('harga_satuan', 15, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_brand_details');
    }
};
