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
        Schema::create('tagihan_brands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained('brands');
            $table->date('bulan');
            $table->decimal('total_tagihan', 12, 2);
            $table->string('status')->default('belum_dibayar');
            $table->date('tanggal_jatuh_tempo')->nullable();
            $table->date('tanggal_dibayar')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
            $table->unique(['brand_id', 'bulan']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tagihan_brands');
    }
};
