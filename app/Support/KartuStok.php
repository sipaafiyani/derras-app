<?php

namespace App\Support;

use App\Models\ArtikelVariant;
use App\Models\PenyesuaianStok;
use App\Models\PengirimanDetail;
use App\Models\ProduksiEksternal;
use App\Models\ProduksiHarian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Membangun "kartu stok" (buku besar mutasi stok) untuk SATU varian: menggabungkan 4
 * sumber mutasi jadi satu daftar kronologis dengan saldo berjalan.
 *
 * Sumber:
 * - produksi_harians       -> masuk  ("Produksi pegawai")
 * - produksi_eksternals    -> masuk  ("Produksi subkontraktor")
 * - pengiriman_details     -> keluar ("Pengiriman ...")
 * - penyesuaian_stoks      -> masuk/keluar (manual atau hasil opname)
 *
 * Dipakai bareng oleh App\Filament\Pages\KartuStok dan
 * App\Http\Controllers\KartuStokPdfController supaya angkanya identik.
 */
class KartuStok
{
    /**
     * @return array{
     *     variant: ArtikelVariant,
     *     dari: ?Carbon,
     *     sampai: ?Carbon,
     *     saldo_awal: int,
     *     baris: Collection<int, array{tanggal: Carbon, keterangan: string, masuk: int, keluar: int, saldo: int}>,
     *     saldo_akhir: int,
     *     total_masuk: int,
     *     total_keluar: int,
     * }
     */
    public static function untukVarian(ArtikelVariant $variant, ?string $dari = null, ?string $sampai = null): array
    {
        $dariCarbon = filled($dari) ? Carbon::parse($dari)->startOfDay() : null;
        $sampaiCarbon = filled($sampai) ? Carbon::parse($sampai)->endOfDay() : null;

        $mutasi = static::kumpulkanMutasi($variant->id)
            ->sortBy([
                ['tanggal_urut', 'asc'],
                ['sumber_urut', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        $saldoAwal = 0;
        $totalMasuk = 0;
        $totalKeluar = 0;
        $baris = collect();
        $saldo = 0;

        foreach ($mutasi as $m) {
            if ($dariCarbon && $m['tanggal']->lt($dariCarbon)) {
                $saldoAwal += $m['masuk'] - $m['keluar'];

                continue;
            }

            if ($sampaiCarbon && $m['tanggal']->gt($sampaiCarbon)) {
                continue;
            }

            if ($baris->isEmpty()) {
                $saldo = $saldoAwal;
            }

            $saldo += $m['masuk'] - $m['keluar'];
            $totalMasuk += $m['masuk'];
            $totalKeluar += $m['keluar'];

            $baris->push([
                'tanggal' => $m['tanggal'],
                'keterangan' => $m['keterangan'],
                'masuk' => $m['masuk'],
                'keluar' => $m['keluar'],
                'saldo' => $saldo,
            ]);
        }

        return [
            'variant' => $variant,
            'dari' => $dariCarbon,
            'sampai' => $sampaiCarbon,
            'saldo_awal' => $saldoAwal,
            'baris' => $baris,
            'saldo_akhir' => $baris->isEmpty() ? $saldoAwal : $saldo,
            'total_masuk' => $totalMasuk,
            'total_keluar' => $totalKeluar,
        ];
    }

    /**
     * @return Collection<int, array{tanggal: Carbon, tanggal_urut: int, sumber_urut: int, id: int, keterangan: string, masuk: int, keluar: int}>
     */
    protected static function kumpulkanMutasi(int $variantId): Collection
    {
        $produksi = ProduksiHarian::query()
            ->where('artikel_variant_id', $variantId)
            ->with('pegawai')
            ->get()
            ->map(fn (ProduksiHarian $r): array => static::baris(
                Carbon::parse($r->tanggal),
                1,
                $r->id,
                'Produksi pegawai — ' . ($r->pegawai->nama ?? '-'),
                masuk: (int) $r->jumlah_pcs,
            ));

        $eksternal = ProduksiEksternal::query()
            ->where('artikel_variant_id', $variantId)
            ->with('subkontraktor')
            ->get()
            ->map(fn (ProduksiEksternal $r): array => static::baris(
                Carbon::parse($r->tanggal),
                2,
                $r->id,
                'Produksi subkontraktor — ' . ($r->subkontraktor->nama_konveksi ?? '-'),
                masuk: (int) $r->jumlah_pcs,
            ));

        $pengiriman = PengirimanDetail::query()
            ->where('artikel_variant_id', $variantId)
            ->with('pengiriman.brand')
            ->get()
            ->map(fn (PengirimanDetail $r): array => static::baris(
                Carbon::parse($r->pengiriman->tanggal_kirim),
                3,
                $r->id,
                trim('Pengiriman ' . ($r->pengiriman->no_surat_jalan ?? '')) . ' — ' . ($r->pengiriman->brand->nama_brand ?? '-'),
                keluar: (int) $r->jumlah_dikirim,
            ));

        $penyesuaian = PenyesuaianStok::query()
            ->where('artikel_variant_id', $variantId)
            ->with('stokOpnameDetail.stokOpname')
            ->get()
            ->map(function (PenyesuaianStok $r): array {
                if ($opname = $r->stokOpnameDetail?->stokOpname) {
                    $keterangan = 'Koreksi Opname ' . $opname->nomor;
                } else {
                    $keterangan = $r->kategori . (filled($r->catatan) ? ' — ' . $r->catatan : '');
                }

                return static::baris(
                    Carbon::parse($r->tanggal),
                    4,
                    $r->id,
                    $keterangan,
                    masuk: $r->arah === 'masuk' ? (int) $r->jumlah_pcs : 0,
                    keluar: $r->arah === 'keluar' ? (int) $r->jumlah_pcs : 0,
                );
            });

        return $produksi
            ->concat($eksternal)
            ->concat($pengiriman)
            ->concat($penyesuaian)
            ->values();
    }

    /**
     * @return array{tanggal: Carbon, tanggal_urut: int, sumber_urut: int, id: int, keterangan: string, masuk: int, keluar: int}
     */
    protected static function baris(Carbon $tanggal, int $sumberUrut, int $id, string $keterangan, int $masuk = 0, int $keluar = 0): array
    {
        return [
            'tanggal' => $tanggal,
            'tanggal_urut' => $tanggal->timestamp,
            'sumber_urut' => $sumberUrut,
            'id' => $id,
            'keterangan' => $keterangan,
            'masuk' => $masuk,
            'keluar' => $keluar,
        ];
    }
}
