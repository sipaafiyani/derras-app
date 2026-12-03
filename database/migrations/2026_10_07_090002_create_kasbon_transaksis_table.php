<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Kartu Kasbon PER PEGAWAI (beda dari hutang_bahan_baku_transaksi yang satu akun
     * GLOBAL) -- dua jenis transaksi, nominal SELALU positif, arah ditentukan `jenis`:
     * - 'pinjam': pegawai menerima kasbon (uang muka) -> MENAMBAH saldo kasbon pegawai.
     * - 'potong': potongan kasbon yang diterapkan ke gaji -> MENGURANGI saldo kasbon.
     *   Baris 'potong' bisa dibuat MANUAL (admin mencatat potongan di luar siklus gajian)
     *   ATAU OTOMATIS saat CatatanGajianHarian::finalisasiMinggu() (lihat
     *   catatan_gajian_harian_id di bawah).
     *
     * "Saldo kasbon saat ini" TIDAK disimpan sebagai kolom -- SELALU dihitung
     * (KasbonTransaksi::saldoPegawai()), konsisten dengan HutangBahanBakuTransaksi.
     *
     * catatan_gajian_harian_id NULLABLE -- NULL untuk transaksi manual (pinjam baru, atau
     * potongan manual di luar gajian mingguan); TERISI kalau baris 'potong' ini di-generate
     * OTOMATIS oleh finalisasi gajian minggu tersebut -- menandai baris itu read-only (tidak
     * boleh diedit/dihapus manual lewat Resource, lihat KasbonTransaksi::$dihasilkanOtomatis),
     * pola yang sama dengan PenyesuaianStok::stok_opname_detail_id.
     */
    public function up(): void
    {
        Schema::create('kasbon_transaksis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawais');
            $table->date('tanggal');
            $table->string('jenis');
            $table->decimal('nominal', 15, 2);
            $table->text('keterangan')->nullable();
            $table->foreignId('catatan_gajian_harian_id')->nullable()->constrained('catatan_gajian_harians');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kasbon_transaksis');
    }
};
