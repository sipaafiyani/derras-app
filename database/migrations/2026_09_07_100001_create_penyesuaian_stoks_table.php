<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penyesuaian stok manual: stok masuk / keluar yang TIDAK berasal dari produksi harian,
     * produksi eksternal, atau pengiriman -- mis. stok awal, retur dari brand, barang rusak,
     * sampel, atau koreksi hasil stok opname.
     *
     * Tabel ini murni ADITIF terhadap perhitungan sisa stok yang sudah ada
     * (ArtikelVariant::getSisaStokAttribute()) -- tabel kosong = angka stok lama tidak
     * berubah sama sekali.
     *
     * Kolom `stok_opname_detail_id` ditambahkan di migration terpisah setelah tabel
     * stok_opname_details dibuat (baris hasil opname menunjuk ke detail opname asalnya).
     */
    public function up(): void
    {
        Schema::create('penyesuaian_stoks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artikel_variant_id')->constrained('artikel_variants');
            $table->date('tanggal');
            // 'masuk' menambah stok, 'keluar' mengurangi. jumlah_pcs SELALU positif --
            // arah yang menentukan tanda, bukan nilai negatif (biar konsisten dengan
            // produksi/pengiriman yang juga selalu positif).
            $table->enum('arah', ['masuk', 'keluar']);
            $table->integer('jumlah_pcs');
            $table->string('kategori');
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['artikel_variant_id', 'tanggal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penyesuaian_stoks');
    }
};
