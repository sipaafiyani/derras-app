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
        Schema::create('produksi_eksternals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subkontraktor_id')->constrained('subkontraktors');
            $table->foreignId('artikel_id')->constrained('artikels');
            $table->date('tanggal');
            $table->integer('jumlah_pcs');
            $table->decimal('harga_beli_per_pcs_saat_itu', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('produksi_eksternals');
    }
};
