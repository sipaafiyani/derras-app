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
        Schema::create('subkontraktor_artikel_harga', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subkontraktor_id')->constrained('subkontraktors');
            $table->foreignId('artikel_id')->constrained('artikels');
            $table->decimal('harga_beli_per_pcs', 12, 2);
            $table->date('berlaku_mulai');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subkontraktor_artikel_harga');
    }
};
