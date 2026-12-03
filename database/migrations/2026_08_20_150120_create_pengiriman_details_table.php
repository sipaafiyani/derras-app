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
        Schema::create('pengiriman_details', function (Blueprint $table) {
        $table->id();
        $table->foreignId('pengiriman_id')->constrained('pengirimans')->cascadeOnDelete();
        $table->foreignId('artikel_id')->constrained('artikels');
        $table->integer('jumlah_dikirim');
        $table->decimal('harga_jual_saat_itu', 12, 2);
        $table->decimal('subtotal', 12, 2);
        $table->timestamps();
    });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pengiriman_details');
    }
};
