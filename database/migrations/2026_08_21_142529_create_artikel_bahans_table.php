<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tabel pivot artikel<->bahan dibuat "bare" di sini (cuma relasinya) -- kolom
     * perkiraan_pemakaian_per_pcs & catatan_perkiraan sengaja ditambahkan lewat migration
     * alter terpisah sesudah ini (alter_artikel_bahans_add_perkiraan_pemakaian), sesuai
     * pembagian BAGIAN 1 di spesifikasi task ini.
     */
    public function up(): void
    {
        Schema::create('artikel_bahans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artikel_id')->constrained('artikels');
            $table->foreignId('bahan_id')->constrained('bahans');
            $table->timestamps();
            $table->unique(['artikel_id', 'bahan_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('artikel_bahans');
    }
};
