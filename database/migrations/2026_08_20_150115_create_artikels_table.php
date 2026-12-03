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
        Schema::create('artikels', function (Blueprint $table) {
        $table->id();
        $table->foreignId('brand_id')->constrained('brands');
        $table->string('kode_artikel');
        $table->string('nama_artikel');
        $table->decimal('upah_jahit_per_pcs', 12, 2);
        $table->decimal('harga_jual_per_pcs', 12, 2);
        $table->date('berlaku_mulai');
        $table->timestamps();
        $table->unique(['brand_id', 'kode_artikel']);
    });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('artikels');
    }
};
