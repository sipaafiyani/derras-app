<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu baris per varian yang dihitung dalam satu sesi opname.
     *
     * - stok_sistem : snapshot sisa stok versi sistem, di-ambil ulang saat FINALISASI
     *                 (bukan saat generate) supaya transaksi yang masuk selama proses
     *                 hitung ikut terhitung.
     * - stok_fisik  : hasil hitung fisik. NULL = belum/tidak dihitung -> dilewati saat
     *                 finalisasi (opname parsial diperbolehkan), tidak menghasilkan
     *                 penyesuaian.
     * - selisih     : stok_fisik - stok_sistem, disimpan saat finalisasi.
     */
    public function up(): void
    {
        Schema::create('stok_opname_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stok_opname_id')->constrained('stok_opnames')->cascadeOnDelete();
            $table->foreignId('artikel_variant_id')->constrained('artikel_variants');
            $table->integer('stok_sistem')->default(0);
            $table->integer('stok_fisik')->nullable();
            $table->integer('selisih')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->unique(['stok_opname_id', 'artikel_variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stok_opname_details');
    }
};
