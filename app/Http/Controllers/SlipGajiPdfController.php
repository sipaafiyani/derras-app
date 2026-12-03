<?php

namespace App\Http\Controllers;

use App\Models\Pegawai;
use App\Models\ProduksiHarian;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SlipGajiPdfController extends Controller
{
    public function __invoke(Request $request, Pegawai $pegawai)
    {
        $validated = $request->validate([
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
        ]);

        $tanggalMulai = $validated['tanggal_mulai'];
        $tanggalSelesai = $validated['tanggal_selesai'];

        $rincian = ProduksiHarian::query()
            ->where('pegawai_id', $pegawai->id)
            ->whereBetween('tanggal', [$tanggalMulai, $tanggalSelesai])
            ->with('artikelVariant.artikel')
            ->orderBy('tanggal')
            ->get();

        $total = (float) $rincian->sum('subtotal');

        $pdf = Pdf::loadView('pdf.slip-gaji', [
            'pegawai' => $pegawai,
            'tanggalMulai' => $tanggalMulai,
            'tanggalSelesai' => $tanggalSelesai,
            'rincian' => $rincian,
            'total' => $total,
        ]);

        $namaFile = Str::slug($pegawai->nama) . '.pdf';
        $path = "gaji/{$tanggalMulai}_{$tanggalSelesai}/{$namaFile}";

        // Simpan salinan permanen ke disk 'dokumen', lalu stream ke browser untuk dilihat/diprint.
        $pdf->save($path, 'dokumen');

        return $pdf->stream($namaFile);
    }
}
