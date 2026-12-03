<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon -- daftar bahan (roll kain) yang dipakai 1 PO, BISA LEBIH DARI
     * 1 baris (kasus warna kombinasi, mis. Hitam dipakai utk Badan + Abu utk Lengan dalam 1
     * produk yang sama). jumlah_roll di sini = alokasi RENCANA per bahan (bisa tidak rata
     * antar bahan), divalidasi di level aplikasi supaya totalnya tidak melebihi
     * pesanans.jumlah_roll -- bukan constraint DB karena melibatkan agregasi antar baris.
     *
     * cascadeOnDelete pada pesanan_id -- pola sama seperti pesanan_details, baris ini murni
     * detail milik PO induknya, tidak py makna berdiri sendiri kalau PO-nya dihapus.
     *
     * unique(pesanan_id, bahan_id) -- 1 bahan cuma boleh muncul sekali per PO (kalau perlu
     * roll tambahan untuk bahan yang sama, itu nambah angka jumlah_roll di baris yang sudah
     * ada, bukan baris baru).
     */
    public function up(): void
    {
        Schema::create('pesanan_bahans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pesanan_id')->constrained('pesanans')->cascadeOnDelete();
            $table->foreignId('bahan_id')->constrained('bahans');
            $table->integer('jumlah_roll');
            $table->timestamps();
            $table->unique(['pesanan_id', 'bahan_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pesanan_bahans');
    }
};
