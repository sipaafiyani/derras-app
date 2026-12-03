<?php

namespace App\Http\Controllers;

use App\Models\StokOpname;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

class StokOpnamePdfController extends Controller
{
    public function __invoke(StokOpname $stokOpname)
    {
        $stokOpname->load([
            'brand',
            'details.artikelVariant.artikel',
            'details.artikelVariant.warna',
            'details.artikelVariant.ukuran',
        ]);

        $pdf = Pdf::loadView('pdf.stok-opname', [
            'opname' => $stokOpname,
        ]);

        $namaFile = Str::slug($stokOpname->nomor) . '.pdf';

        $pdf->save("stok-opname/{$namaFile}", 'dokumen');

        return $pdf->stream($namaFile);
    }
}
