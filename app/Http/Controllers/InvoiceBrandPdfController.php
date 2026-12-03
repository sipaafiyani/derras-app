<?php

namespace App\Http\Controllers;

use App\Models\InvoiceBrand;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

class InvoiceBrandPdfController extends Controller
{
    public function __invoke(InvoiceBrand $invoiceBrand)
    {
        $invoiceBrand->load([
            'brand',
            'pengiriman',
            'detail.artikelVariant.artikel',
            'detail.artikelVariant.warna',
            'detail.artikelVariant.ukuran',
        ]);

        $pdf = Pdf::loadView('pdf.invoice-brand', [
            'invoice' => $invoiceBrand,
        ]);

        $namaFile = Str::slug($invoiceBrand->nomor_tagihan) . '.pdf';

        // Salinan permanen ke disk 'dokumen' lalu stream ke browser -- pola sama dengan
        // KwitansiPembayaranPdfController / TagihanBrandPdfController.
        $pdf->save("invoice/{$namaFile}", 'dokumen');

        return $pdf->stream($namaFile);
    }
}
