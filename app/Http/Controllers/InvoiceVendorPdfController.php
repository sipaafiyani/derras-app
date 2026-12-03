<?php

namespace App\Http\Controllers;

use App\Models\InvoiceVendor;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

class InvoiceVendorPdfController extends Controller
{
    public function __invoke(InvoiceVendor $invoiceVendor)
    {
        $invoiceVendor->load([
            'subkontraktor',
            'details.artikelVariant.artikel',
            'details.artikelVariant.warna',
            'details.artikelVariant.ukuran',
        ]);

        $pdf = Pdf::loadView('pdf.invoice-vendor', [
            'invoiceVendor' => $invoiceVendor,
        ]);

        $namaFile = Str::slug($invoiceVendor->nomor) . '.pdf';

        // Salinan permanen ke disk 'dokumen' lalu stream ke browser -- pola sama dengan
        // InvoiceBrandPdfController (brand).
        $pdf->save("invoice-vendor/{$namaFile}", 'dokumen');

        return $pdf->stream($namaFile);
    }
}
