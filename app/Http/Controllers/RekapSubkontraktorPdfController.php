<?php

namespace App\Http\Controllers;

use App\Models\ProduksiEksternal;
use App\Models\Subkontraktor;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RekapSubkontraktorPdfController extends Controller
{
    public function __invoke(Request $request, Subkontraktor $subkontraktor)
    {
        $validated = $request->validate([
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
        ]);

        $tanggalMulai = $validated['tanggal_mulai'];
        $tanggalSelesai = $validated['tanggal_selesai'];

        $rincian = ProduksiEksternal::query()
            ->where('subkontraktor_id', $subkontraktor->id)
            ->whereBetween('tanggal', [$tanggalMulai, $tanggalSelesai])
            ->with('artikelVariant.artikel')
            ->orderBy('tanggal')
            ->get();

        $total = (float) $rincian->sum('subtotal');

        $pdf = Pdf::loadView('pdf.rekap-subkontraktor', [
            'subkontraktor' => $subkontraktor,
            'tanggalMulai' => $tanggalMulai,
            'tanggalSelesai' => $tanggalSelesai,
            'rincian' => $rincian,
            'total' => $total,
        ]);

        $namaFile = Str::slug($subkontraktor->nama_konveksi) . '.pdf';
        $path = "subkontraktor/{$tanggalMulai}_{$tanggalSelesai}/{$namaFile}";

        // Simpan salinan permanen ke disk 'dokumen', lalu stream ke browser untuk dilihat/diprint.
        $pdf->save($path, 'dokumen');

        return $pdf->stream($namaFile);
    }
}
