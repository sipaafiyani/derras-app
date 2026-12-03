<?php

namespace App\Http\Controllers;

use App\Models\Pengiriman;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

class SuratJalanPdfController extends Controller
{
    public function __invoke(Pengiriman $pengiriman)
    {
        $pengiriman->load([
            'brand',
            'details.artikelVariant.artikel',
            'details.artikelVariant.warna',
            'details.artikelVariant.ukuran',
        ]);

        $pdf = Pdf::loadView('pdf.surat-jalan', [
            'pengiriman' => $pengiriman,
        ]);

        $namaFile = Str::slug($pengiriman->no_surat_jalan ?: 'surat-jalan-' . $pengiriman->id) . '.pdf';

        // Salinan permanen ke disk 'dokumen' lalu stream ke browser (buka di tab baru &
        // bisa langsung Ctrl+P) -- pola sama dengan KwitansiPembayaranPdfController /
        // TagihanBrandPdfController.
        $pdf->save("surat-jalan/{$namaFile}", 'dokumen');

        return $pdf->stream($namaFile);
    }
}
