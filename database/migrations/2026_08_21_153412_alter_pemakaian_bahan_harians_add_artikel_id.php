<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * artikel_id tidak ada di skema awal pemakaian_bahan_harians -- dibutuhkan supaya form
     * "Pemakaian Bahan Harian" bisa dikelompokkan per artikel+tanggal (lihat
     * PemakaianBahanHarianResource). Ditambahkan sebagai NOT NULL langsung (bukan
     * nullable+backfill) karena tabel dikonfirmasi masih kosong -- 0 baris -- sebelum
     * migration ini jalan, tidak ada data lama yang perlu di-backfill.
     *
     * unique(artikel_id, bahan_id, tanggal): satu bahan cuma boleh dicatat sekali per
     * artikel per tanggal -- mencegah duplikasi baris pemakaian yang sama persis.
     */
    public function up(): void
    {
        Schema::table('pemakaian_bahan_harians', function (Blueprint $table) {
            $table->foreignId('artikel_id')->after('id')->constrained('artikels');
            $table->unique(['artikel_id', 'bahan_id', 'tanggal']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pemakaian_bahan_harians', function (Blueprint $table) {
            $table->dropUnique(['artikel_id', 'bahan_id', 'tanggal']);
            $table->dropConstrainedForeignId('artikel_id');
        });
    }
};
