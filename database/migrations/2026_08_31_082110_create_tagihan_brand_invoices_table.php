<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Pivot murni id+timestamps (model App\Models\TagihanBrandInvoice) -- menghubungkan
     * TagihanBrandRecord (tabel tagihan_brands, baris "batch invoice" baru) dengan
     * InvoiceBrand yang tergabung di dalamnya.
     */
    public function up(): void
    {
        Schema::create('tagihan_brand_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tagihan_brand_id');
            $table->unsignedBigInteger('invoice_brand_id');
            $table->timestamps();

            // 1 invoice cuma boleh masuk ke 1 tagihan.
            $table->unique('invoice_brand_id');
            // Jaga-jaga tambahan -- kombinasi ini otomatis tidak mungkin duplikat kalau
            // unique(invoice_brand_id) di atas sudah berlaku, tapi eksplisit lebih aman
            // & jelas maksudnya buat pembaca kode.
            $table->unique(['tagihan_brand_id', 'invoice_brand_id']);

            $table->foreign('tagihan_brand_id')
                ->references('id')->on('tagihan_brands')->cascadeOnDelete();
            $table->foreign('invoice_brand_id')
                ->references('id')->on('invoice_brands')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tagihan_brand_invoices');
    }
};
