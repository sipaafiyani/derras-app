<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Sistem InvoiceVendor -- paralel sisi vendor (subkontraktor) dari InvoiceBrand yang
     * sudah ada di sisi brand/customer, dengan pola yang SAMA PERSIS (invoicing per-item +
     * tracking pembayaran parsial lewat PembayaranVendor). SENGAJA terpisah total dari
     * App\Filament\Pages\RekapPembayaranSubkontraktor (laporan REKAP lama, dihitung live
     * dari produksi_eksternals + snapshot ke periode_pembayaran_subkontraktors) -- keduanya
     * tidak saling mengacu lewat foreign key atau query apa pun, persis pola InvoiceBrand vs
     * TagihanBrand lama (lihat dokblok App\Models\InvoiceBrand).
     *
     * nomor format "IV/2026/08/0001" (reset per bulan, dicari dari nomor TERBESAR bukan
     * COUNT) -- pola yang sama dengan Pembayaran::generateNomorKwitansi() (format
     * "KWT/YYYY/MM/0001"), BUKAN pola InvoiceBrand::generateNomorTagihan() (format
     * "DRS/INV{ymd}NN", reset harian) -- dipilih karena user secara eksplisit minta format
     * "IV/2026/08/0001" (reset bulanan, 4 digit urutan).
     */
    public function up(): void
    {
        Schema::create('invoice_vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subkontraktor_id')->constrained('subkontraktors');
            $table->string('nomor')->unique();
            $table->date('tanggal_tagihan');
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_vendors');
    }
};
