<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Kartu Hutang Bahan Baku -- satu akun hutang GLOBAL (bukan per vendor, SENGAJA tidak
     * ada kolom vendor_id sama sekali) untuk pembelian bahan baku (kain), menggantikan
     * pencatatan manual di Excel yang "Sisa Hutang"-nya dihitung tangan per baris (rawan
     * salah). Tabel ini BERDIRI SENDIRI, TIDAK ADA foreign key ke bahans/subkontraktors/
     * tabel modul lain manapun -- murni pencatatan hutang, tidak terhubung ke stok Bahan
     * Baku yang sudah ada sama sekali.
     *
     * "Sisa Hutang" TIDAK disimpan sebagai kolom di sini -- SELALU dihitung sebagai saldo
     * berjalan dari akumulasi (jenis, nominal) terurut kronologis, lihat
     * HutangBahanBakuTransaksi::scopeDenganSaldoBerjalan(). nominal SELALU positif, arah
     * tambah/kurang ditentukan kolom jenis (bukan tanda +/- pada nominal) -- pola yang sama
     * dengan invoice_brand_detail_retur.qty_retur (selalu positif, arahnya implisit dari
     * konteks kolom, bukan dari tanda angka).
     *
     * jenis SENGAJA string biasa (BUKAN DB enum) -- konsisten dengan konvensi project ini
     * yang sudah dipegang di SELURUH migration lain (mis. target_produksis.status/sumber,
     * pegawais.status, dst): nilai valid divalidasi di level aplikasi (form Filament),
     * bukan constraint DB enum -- lebih mudah diperluas/diubah di masa depan tanpa
     * migration ALTER, dan konsisten format dengan seluruh kolom status/jenis lain di
     * project ini.
     */
    public function up(): void
    {
        Schema::create('hutang_bahan_baku_transaksi', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal');
            $table->string('jenis');
            $table->text('keterangan')->nullable();
            $table->decimal('nominal', 15, 2);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hutang_bahan_baku_transaksi');
    }
};
