<?php

namespace App\Http\Controllers;

use App\Models\Pembayaran;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

class KwitansiPembayaranPdfController extends Controller
{
    public function __invoke(Pembayaran $pembayaran)
    {
        // Pembayaran menyasar SATU dari dua target yang saling eksklusif (lihat
        // App\Models\Pembayaran::booted()): invoice tunggal (invoiceBrand, alur LAMA) atau
        // batch TagihanBrandRecord (tagihanBrand, alur BARU) -- keduanya di-eager-load
        // sekaligus di sini (yang tidak relevan otomatis balik null), lihat percabangan
        // dual-mode di resources/views/pdf/kwitansi-pembayaran.blade.php.
        $pembayaran->load([
            'invoiceBrand.brand',
            'tagihanBrand.brand',
            'details.invoiceBrandDetail.artikelVariant.artikel',
            'details.invoiceBrandDetail.artikelVariant.warna',
            'details.invoiceBrandDetail.artikelVariant.ukuran',
            'details.invoiceBrand',
        ]);

        $pdf = Pdf::loadView('pdf.kwitansi-pembayaran', [
            'pembayaran' => $pembayaran,
        ]);

        $namaFile = Str::slug($pembayaran->nomor_kwitansi) . '.pdf';
        $path = "kwitansi/{$namaFile}";

        // Simpan salinan permanen ke disk 'dokumen', lalu stream ke browser untuk
        // dilihat/diprint -- pola yang sama dengan TagihanBrandPdfController/
        // SlipGajiPdfController.
        $pdf->save($path, 'dokumen');

        return $pdf->stream($namaFile);
    }
}
