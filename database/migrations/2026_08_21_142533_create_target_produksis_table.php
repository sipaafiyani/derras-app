<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `sumber` dan `status` sengaja string biasa (bukan DB enum) -- nilai yang valid
     * ('otomatis_pesanan'/'manual' untuk sumber, 'aktif'/'selesai' untuk status) divalidasi
     * di level aplikasi, sama seperti pola status di pegawais/tagihan_brands/periode_gajis.
     *
     * pesanan_id nullable: hanya terisi kalau sumber = 'otomatis_pesanan'. Ini invariant
     * aplikasi (bukan constraint DB) -- lihat TargetProduksi model.
     */
    public function up(): void
    {
        Schema::create('target_produksis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artikel_id')->constrained('artikels');
            $table->integer('jumlah_target');
            $table->string('sumber');
            $table->foreignId('pesanan_id')->nullable()->constrained('pesanans');
            $table->string('status')->default('aktif');
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('target_produksis');
    }
};
