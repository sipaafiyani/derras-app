<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\TagihanBrandRecord;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TagihanBrandPdfController extends Controller
{
    public function __invoke(Request $request, Brand $brand)
    {
        $validated = $request->validate([
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
        ]);

        $tanggalMulai = $validated['tanggal_mulai'];
        $tanggalSelesai = $validated['tanggal_selesai'];

        // Digroup per VARIAN (artikel+warna+ukuran) -- lihat catatan sama di
        // TagihanBrand::getRincianTagihan() (halaman Filament-nya). Warna & ukuran sekarang
        // master data (tabel warnas/ukurans), bukan string langsung di artikel_variants --
        // join tambahan diperlukan untuk ambil nama_warna/nama_ukuran.
        //
        // leftJoin ke warnas (BUKAN join biasa) -- warna_id nullable (artikel "polos" tanpa
        // varian warna), INNER JOIN akan diam-diam membuang baris pengiriman artikel polos
        // dari PDF tagihan ini. Lihat dokblok sama persis di TagihanBrand::getRincianTagihan().
        $rincian = DB::table('pengiriman_details')
            ->join('artikel_variants', 'artikel_variants.id', '=', 'pengiriman_details.artikel_variant_id')
            ->join('artikels', 'artikels.id', '=', 'artikel_variants.artikel_id')
            ->leftJoin('warnas', 'warnas.id', '=', 'artikel_variants.warna_id')
            ->join('ukurans', 'ukurans.id', '=', 'artikel_variants.ukuran_id')
            ->join('pengirimans', 'pengirimans.id', '=', 'pengiriman_details.pengiriman_id')
            ->where('pengirimans.brand_id', $brand->id)
            ->whereBetween('pengirimans.tanggal_kirim', [$tanggalMulai, $tanggalSelesai])
            ->groupBy('artikel_variants.id', 'artikels.nama_artikel', 'warnas.nama_warna', 'ukurans.nama_ukuran')
            ->orderBy('artikels.nama_artikel')
            ->orderBy('warnas.nama_warna')
            ->orderBy('ukurans.nama_ukuran')
            ->select([
                'artikels.nama_artikel',
                'warnas.nama_warna as warna',
                'ukurans.nama_ukuran as ukuran',
                DB::raw('SUM(pengiriman_details.jumlah_dikirim) as total_jumlah_dikirim'),
                DB::raw('SUM(pengiriman_details.subtotal) as total_subtotal'),
            ])
            ->get();

        $total = (float) $rincian->sum('total_subtotal');

        // Catat tagihan piutang untuk brand+periode ini kalau belum pernah dicetak sebelumnya.
        // Sengaja pakai firstOrCreate (bukan updateOrCreate) supaya total_tagihan yang sudah
        // tercatat tidak berubah retroaktif kalau ada pengiriman baru ditambahkan setelah
        // tagihan ini dicetak untuk pertama kalinya.
        TagihanBrandRecord::firstOrCreate(
            [
                'brand_id' => $brand->id,
                'tanggal_mulai' => $tanggalMulai,
                'tanggal_selesai' => $tanggalSelesai,
            ],
            [
                'total_tagihan' => $total,
                'status' => 'belum_dibayar',
            ],
        );

        $pdf = Pdf::loadView('pdf.tagihan-brand', [
            'brand' => $brand,
            'tanggalMulai' => $tanggalMulai,
            'tanggalSelesai' => $tanggalSelesai,
            'rincian' => $rincian,
            'total' => $total,
        ]);

        $namaFile = Str::slug($brand->nama_brand) . '-' . $tanggalMulai . '_' . $tanggalSelesai . '.pdf';
        $path = "tagihan/{$namaFile}";

        $pdf->save($path, 'dokumen');

        return $pdf->stream($namaFile);
    }
}
