<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon, Tahap 4 -- stok opname untuk 2 layer stok WIP (Hasil Cutting
     * & Hasil Sablon), pola SAMA PERSIS dengan stok_opnames (lihat dokblok lengkap di sana)
     * TAPI tabel TERPISAH (bukan reuse) -- stok_opnames murni untuk barang jadi
     * (ArtikelVariant::sisa_stok), tidak disentuh sama sekali.
     *
     * jenis_stok ('hasil_cutting'/'hasil_sablon') WAJIB diisi sejak awal (beda dari
     * brand_id yang nullable) -- 1 sesi opname SELALU untuk SATU layer saja (fisiknya
     * memang 2 tumpukan terpisah di lantai produksi, tidak masuk akal digabung 1 sesi).
     */
    public function up(): void
    {
        Schema::create('opname_potongans', function (Blueprint $table) {
            $table->id();
            $table->string('nomor');
            $table->date('tanggal');
            $table->string('jenis_stok');
            $table->foreignId('brand_id')->nullable()->constrained('brands');
            $table->string('status')->default('draft');
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->dateTime('selesai_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('opname_potongans');
    }
};
