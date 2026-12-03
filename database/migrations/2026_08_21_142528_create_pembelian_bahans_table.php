<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pembelian_bahans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bahan_id')->constrained('bahans');
            $table->date('tanggal_beli');
            // Presisi 12,4 (bukan 12,2 seperti kolom uang) -- jumlah bahan baku sering
            // berupa pecahan (mis. 50.5 meter), sama seperti perkiraan_pemakaian_per_pcs
            // di artikel_bahans.
            $table->decimal('jumlah', 12, 4);
            $table->decimal('harga_per_satuan', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pembelian_bahans');
    }
};
