<?php

namespace App\Http\Controllers;

use App\Models\ArtikelVariant;
use App\Support\KartuStok;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class KartuStokPdfController extends Controller
{
    public function __invoke(Request $request, ArtikelVariant $artikelVariant)
    {
        $validated = $request->validate([
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
        ]);

        $artikelVariant->load(['artikel.brand', 'warna', 'ukuran']);

        $kartu = KartuStok::untukVarian(
            $artikelVariant,
            $validated['dari'] ?? null,
            $validated['sampai'] ?? null,
        );

        $pdf = Pdf::loadView('pdf.kartu-stok', [
            'kartu' => $kartu,
        ]);

        $namaFile = Str::slug('kartu-stok-' . $artikelVariant->nama_lengkap) . '.pdf';

        $pdf->save("kartu-stok/{$namaFile}", 'dokumen');

        return $pdf->stream($namaFile);
    }
}
