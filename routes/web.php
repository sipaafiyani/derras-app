<?php

use App\Http\Controllers\HutangBahanBakuPdfController;
use App\Http\Controllers\InvoiceBrandPdfController;
use App\Http\Controllers\InvoiceVendorPdfController;
use App\Http\Controllers\KartuStokPdfController;
use App\Http\Controllers\KwitansiPembayaranPdfController;
use App\Http\Controllers\StokOpnamePdfController;
use App\Http\Controllers\RekapSubkontraktorPdfController;
use App\Http\Controllers\SlipGajiPdfController;
use App\Http\Controllers\SuratJalanPdfController;
use App\Http\Controllers\SuratJalanVendorPdfController;
use App\Http\Controllers\TagihanBatchPdfController;
use App\Http\Controllers\TagihanBrandPdfController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Endpoint cetak PDF untuk halaman laporan custom di panel Filament.
// Dipisah dari route panel Filament (yang mengurus halaman itu sendiri) supaya
// PDF bisa di-stream langsung sebagai response HTTP biasa (bisa dibuka di tab baru & diprint),
// bukan lewat mekanisme download Livewire yang selalu memaksa "Save As".
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/laporan/rekap-gaji/{pegawai}/slip', SlipGajiPdfController::class)
        ->name('laporan.rekap-gaji.slip');

    Route::get('/laporan/tagihan-brand/{brand}/cetak', TagihanBrandPdfController::class)
        ->name('laporan.tagihan-brand.cetak');

    Route::get('/laporan/rekap-subkontraktor/{subkontraktor}/cetak', RekapSubkontraktorPdfController::class)
        ->name('laporan.rekap-subkontraktor.cetak');

    Route::get('/laporan/kwitansi-pembayaran/{pembayaran}/cetak', KwitansiPembayaranPdfController::class)
        ->name('laporan.kwitansi-pembayaran.cetak');

    Route::get('/pengiriman/{pengiriman}/surat-jalan', SuratJalanPdfController::class)
        ->name('pengiriman.surat-jalan.cetak');

    Route::get('/invoice-brand/{invoiceBrand}/cetak', InvoiceBrandPdfController::class)
        ->name('invoice-brand.cetak');

    Route::get('/tagihan-batch/{tagihanBrandRecord}/cetak', TagihanBatchPdfController::class)
        ->name('tagihan-batch.cetak');

    Route::get('/laporan/kartu-stok/{artikelVariant}/cetak', KartuStokPdfController::class)
        ->name('laporan.kartu-stok.cetak');

    Route::get('/laporan/stok-opname/{stokOpname}/cetak', StokOpnamePdfController::class)
        ->name('laporan.stok-opname.cetak');

    Route::get('/invoice-vendor/{invoiceVendor}/surat-jalan', SuratJalanVendorPdfController::class)
        ->name('invoice-vendor.surat-jalan.cetak');

    Route::get('/invoice-vendor/{invoiceVendor}/cetak', InvoiceVendorPdfController::class)
        ->name('invoice-vendor.cetak');

    // Tanpa parameter bound model -- BEDA dari PDF lain yang selalu terikat 1 record
    // (pegawai/subkontraktor/invoice) -- Kartu Hutang Bahan Baku itu SATU akun hutang
    // GLOBAL, jadi cukup query string tanggal_mulai/tanggal_selesai (opsional).
    Route::get('/laporan/hutang-bahan-baku/cetak', HutangBahanBakuPdfController::class)
        ->name('laporan.hutang-bahan-baku.cetak');
});
