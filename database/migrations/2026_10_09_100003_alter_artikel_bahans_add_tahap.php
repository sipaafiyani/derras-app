<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon -- menandai TAHAP pemakaian bahan ('cutting' / 'sablon').
     * Cakupannya menyempit dari rencana awal: bahan KAIN sekarang dikurangi langsung lewat
     * cutting_harian_bahans (jumlah roll aktual, bukan rumus), jadi kolom ini praktis cuma
     * relevan untuk bahan SABLON (tinta dll, tetap dihitung dari perkiraan_pemakaian_per_pcs
     * seperti semula). Default 'sablon' (bukan 'cutting') justru karena itu -- kalau ternyata
     * ada baris artikel_bahans lama yang masih dipakai untuk estimasi kain, defaultnya tidak
     * bikin salah kaprah seolah-olah kain sekarang lewat jalur BOM ini lagi.
     */
    public function up(): void
    {
        Schema::table('artikel_bahans', function (Blueprint $table) {
            $table->string('tahap')->default('sablon')->after('bahan_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artikel_bahans', function (Blueprint $table) {
            $table->dropColumn('tahap');
        });
    }
};
