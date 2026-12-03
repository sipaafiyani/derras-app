<?php

namespace App\Http\Controllers;

use App\Models\TagihanBrandRecord;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TagihanBatchPdfController extends Controller
{
    public function __invoke(Request $request, TagihanBrandRecord $tagihanBrandRecord)
    {
        // Route param bisa saja menunjuk baris "rekap periode" LAMA (tabel tagihan_brands
        // dipakai bareng, lihat dokblok TagihanBrandRecord) -- cetak batch cuma valid utk
        // baris "batch invoice" BARU (tanggal_buat terisi).
        abort_unless($tagihanBrandRecord->tanggal_buat !== null, 404);

        // ?tipe=ringkas -> hanya nomor invoice + tanggal + nominal per invoice (tanpa
        // rincian item). Selain itu (default) -> rincian item per invoice.
        $ringkas = $request->query('tipe') === 'ringkas';

        $relasi = $ringkas
            ? ['brand', 'invoices']
            : [
                'brand',
                'invoices.detail.artikelVariant.artikel',
                'invoices.detail.artikelVariant.warna',
                'invoices.detail.artikelVariant.ukuran',
            ];

        $tagihanBrandRecord->load($relasi);

        $pdf = Pdf::loadView($ringkas ? 'pdf.tagihan-batch-ringkas' : 'pdf.tagihan-batch', [
            'batch' => $tagihanBrandRecord,
        ]);

        $suffix = $ringkas ? '-ringkas' : '';
        $namaFile = 'batch-' . $tagihanBrandRecord->id . '-' . Str::slug($tagihanBrandRecord->brand->nama_brand) . $suffix . '.pdf';

        // Salinan permanen ke disk 'dokumen' lalu stream ke browser -- pola sama dengan
        // InvoiceBrandPdfController / KwitansiPembayaranPdfController.
        $pdf->save("tagihan-batch/{$namaFile}", 'dokumen');

        return $pdf->stream($namaFile);
    }
}
