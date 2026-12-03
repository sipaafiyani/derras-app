<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Modul Cutting & Sablon, Tahap 4 -- penyesuaian manual untuk 2 layer stok WIP, pola
     * SAMA PERSIS dengan penyesuaian_stoks (nominal selalu positif, arah ditentukan kolom
     * 'arah', bukan tanda +/-) TAPI tabel TERPISAH -- penyesuaian_stoks (barang jadi) tidak
     * disentuh sama sekali.
     *
     * jenis_stok menentukan layer mana yang disesuaikan (hasil_cutting/hasil_sablon) --
     * lihat ArtikelVariant::scopeWithStokPotongan().
     */
    public function up(): void
    {
        Schema::create('penyesuaian_potongans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artikel_variant_id')->constrained('artikel_variants');
            $table->string('jenis_stok');
            $table->foreignId('opname_potongan_detail_id')->nullable()->constrained('opname_potongan_details');
            $table->date('tanggal');
            $table->string('arah');
            $table->integer('jumlah_pcs');
            $table->string('kategori');
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('penyesuaian_potongans');
    }
};
