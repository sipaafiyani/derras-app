<?php

namespace App\Http\Controllers;

use App\Models\HutangBahanBakuTransaksi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class HutangBahanBakuPdfController extends Controller
{
    public function __invoke(Request $request)
    {
        // BEDA dari SlipGajiPdfController/RekapSubkontraktorPdfController -- di sana
        // tanggal_mulai/tanggal_selesai WAJIB (required), di sini SENGAJA nullable: kosong
        // berarti cetak SEMUA data dari awal (lihat requirement poin 3).
        $validated = $request->validate([
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
        ]);

        $tanggalMulai = $validated['tanggal_mulai'] ?? null;
        $tanggalSelesai = $validated['tanggal_selesai'] ?? null;

        $data = $this->hitungDataView($tanggalMulai, $tanggalSelesai);

        $pdf = Pdf::loadView('pdf.hutang-bahan-baku', $data);

        $namaFile = 'kartu-hutang-bahan-baku'
            . ($tanggalMulai || $tanggalSelesai ? '_' . ($tanggalMulai ?? 'awal') . '_' . ($tanggalSelesai ?? 'akhir') : '')
            . '.pdf';

        // Simpan salinan permanen ke disk 'dokumen', lalu stream ke browser -- pola sama
        // persis dengan SlipGajiPdfController/RekapSubkontraktorPdfController (dual-output).
        $pdf->save("hutang-bahan-baku/{$namaFile}", 'dokumen');

        return $pdf->stream($namaFile);
    }

    /**
     * Logika perhitungan data PDF diekstrak jadi method TERPISAH (public, bukan cuma
     * inline di __invoke()) SUPAYA bisa dites langsung tanpa perlu parse konten biner PDF
     * (yang tidak praktis diperiksa isinya lewat assertion string biasa) -- dipanggil
     * langsung dari test lewat instantiate controller + panggil method ini, meng-inspeksi
     * array yang dihasilkan.
     *
     * REUSE scope yang SAMA PERSIS dengan List (HutangBahanBakusTable) -- saldo_berjalan
     * dihitung dari SELURUH riwayat DI SINI (fetch semua baris dulu via
     * denganSaldoBerjalan(), TANPA whereBetween di level query), baru difilter tanggal di
     * LEVEL COLLECTION PHP setelahnya. Ini BUKAN pilihan sembarang -- whereBetween() di
     * level query akan jadi WHERE clause yang dievaluasi SEBELUM window function (urutan
     * eksekusi SQL: WHERE lebih dulu), yang akan membuat saldo_berjalan cuma menjumlah
     * baris DALAM rentang filter itu sendiri (seolah histori sebelum tanggal_mulai tidak
     * pernah ada) -- persis pelanggaran requirement poin 3 yang eksplisit dilarang ("filter
     * cuma membatasi baris mana yang DITAMPILKAN, bukan mengubah perhitungan saldo"). Pola
     * yang sama dengan alasan "tidak ada filter/searchable di HutangBahanBakusTable" --
     * lihat dokblok di sana.
     *
     * @return array<string, mixed>
     */
    public function hitungDataView(?string $tanggalMulai, ?string $tanggalSelesai): array
    {
        $semuaTransaksi = HutangBahanBakuTransaksi::query()->denganSaldoBerjalan()->get();

        $rincian = $semuaTransaksi->filter(function (HutangBahanBakuTransaksi $transaksi) use ($tanggalMulai, $tanggalSelesai): bool {
            if ($tanggalMulai && $transaksi->tanggal < $tanggalMulai) {
                return false;
            }

            if ($tanggalSelesai && $transaksi->tanggal > $tanggalSelesai) {
                return false;
            }

            return true;
        })->values();

        // Saldo Awal Periode -- saldo_berjalan baris TERAKHIR sebelum tanggal_mulai (0 kalau
        // tidak ada baris sebelumnya, atau kalau tanggal_mulai kosong/cetak dari awal).
        // Ditampilkan supaya rekonsiliasi footer SELALU benar bahkan saat dicetak
        // SEBAGIAN periode: Saldo Awal + Total Barang Masuk - Total Pembayaran = Saldo
        // Akhir (baris terakhir yang dicetak) -- tanpa ini, footer total dari periode
        // SEBAGIAN tidak akan pernah cocok dengan saldo_berjalan baris terakhir (karena
        // ada histori SEBELUM periode yang ikut menyumbang saldo tapi tidak ikut dijumlah
        // di footer).
        $saldoAwalPeriode = $tanggalMulai
            ? (float) ($semuaTransaksi->where('tanggal', '<', $tanggalMulai)->last()?->saldo_berjalan ?? 0)
            : 0.0;

        $totalBarangMasuk = (float) $rincian->where('jenis', 'barang_masuk')->sum('nominal');
        $totalPembayaran = (float) $rincian->where('jenis', 'pembayaran')->sum('nominal');
        $saldoAkhirPeriode = (float) ($rincian->last()->saldo_berjalan ?? $saldoAwalPeriode);

        // "Sisa Hutang Saat Ini" SELALU angka GLOBAL terkini (reuse
        // totalSisaHutangSaatIni() yang SAMA PERSIS dengan widget di halaman List) -- TIDAK
        // ikut berubah oleh filter tanggal_mulai/tanggal_selesai, beda dari
        // $saldoAkhirPeriode di atas (yang bisa saja cuma "saldo per akhir periode yang
        // dicetak" kalau tanggal_selesai tidak mencakup transaksi paling baru).
        $sisaHutangSaatIni = HutangBahanBakuTransaksi::totalSisaHutangSaatIni();

        return [
            'rincian' => $rincian,
            'tanggalMulai' => $tanggalMulai,
            'tanggalSelesai' => $tanggalSelesai,
            'saldoAwalPeriode' => $saldoAwalPeriode,
            'totalBarangMasuk' => $totalBarangMasuk,
            'totalPembayaran' => $totalPembayaran,
            'saldoAkhirPeriode' => $saldoAkhirPeriode,
            'sisaHutangSaatIni' => $sisaHutangSaatIni,
        ];
    }
}
