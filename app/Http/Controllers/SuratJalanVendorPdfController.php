<?php

namespace App\Http\Controllers;

use App\Models\InvoiceVendor;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

class SuratJalanVendorPdfController extends Controller
{
    public function __invoke(InvoiceVendor $invoiceVendor)
    {
        $invoiceVendor->load([
            'subkontraktor',
            'details.artikelVariant.artikel',
            'details.artikelVariant.warna',
            'details.artikelVariant.ukuran',
        ]);

        $pdf = Pdf::loadView('pdf.surat-jalan-vendor', [
            'invoiceVendor' => $invoiceVendor,
        ]);

        $namaFile = Str::slug('surat-jalan-vendor-' . $invoiceVendor->nomor) . '.pdf';

        // Salinan permanen ke disk 'dokumen' lalu stream ke browser -- pola sama dengan
        // SuratJalanPdfController/InvoiceBrandPdfController (brand).
        $pdf->save("surat-jalan-vendor/{$namaFile}", 'dokumen');

        return $pdf->stream($namaFile);
    }
}
