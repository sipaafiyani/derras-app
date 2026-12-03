<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\RekapGaji;
use App\Filament\Pages\RekapPembayaranSubkontraktor;
use App\Filament\Pages\StokArtikel;
use App\Filament\Pages\TagihanBrand;
use App\Models\ArtikelVariant;
use App\Models\ProduksiEksternal;
use App\Models\ProduksiHarian;
use App\Models\TagihanBrandRecord;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LaporanOverviewWidget extends StatsOverviewWidget
{
    // -3 (AccountWidget) render duluan, widget ini nempel tepat di bawahnya, sebelum widget
    // lain yang tidak set $sort eksplisit (default -1).
    protected static ?int $sort = -2;

    protected function getStats(): array
    {
        $awalMinggu = now()->startOfWeek();
        $akhirMinggu = now()->endOfWeek();

        $totalGajiMingguIni = (float) ProduksiHarian::query()
            ->whereBetween('tanggal', [$awalMinggu, $akhirMinggu])
            ->sum('subtotal');

        $jumlahPegawaiMingguIni = ProduksiHarian::query()
            ->whereBetween('tanggal', [$awalMinggu, $akhirMinggu])
            ->distinct()
            ->count('pegawai_id');

        $totalPembayaranVendorMingguIni = (float) ProduksiEksternal::query()
            ->whereBetween('tanggal', [$awalMinggu, $akhirMinggu])
            ->sum('subtotal');

        $jumlahVendorMingguIni = ProduksiEksternal::query()
            ->whereBetween('tanggal', [$awalMinggu, $akhirMinggu])
            ->distinct()
            ->count('subkontraktor_id');

        $tagihanBelumLunasQuery = TagihanBrandRecord::query()->where('status', '!=', 'lunas');
        $totalTagihanBelumLunas = (float) $tagihanBelumLunasQuery->clone()->sum('total_tagihan');
        $jumlahTagihanBelumLunas = $tagihanBelumLunasQuery->clone()->count();

        [$totalSisaStok, $jumlahVarianHabis] = $this->hitungRingkasanStok();

        return [
            Stat::make('Gaji Pegawai Minggu Ini', 'Rp ' . number_format($totalGajiMingguIni, 0, ',', '.'))
                ->description("{$jumlahPegawaiMingguIni} pegawai kerja minggu ini")
                ->descriptionIcon(Heroicon::OutlinedUserGroup)
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('warning')
                ->url(RekapGaji::getUrl()),

            Stat::make('Pembayaran Vendor Minggu Ini', 'Rp ' . number_format($totalPembayaranVendorMingguIni, 0, ',', '.'))
                ->description("{$jumlahVendorMingguIni} vendor kirim minggu ini")
                ->descriptionIcon(Heroicon::OutlinedTruck)
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('info')
                ->url(RekapPembayaranSubkontraktor::getUrl()),

            Stat::make('Tagihan Belum Dibayar', 'Rp ' . number_format($totalTagihanBelumLunas, 0, ',', '.'))
                ->description($jumlahTagihanBelumLunas > 0 ? "{$jumlahTagihanBelumLunas} brand belum bayar" : 'Semua tagihan lunas')
                ->descriptionIcon($jumlahTagihanBelumLunas > 0 ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle)
                ->icon(Heroicon::OutlinedReceiptPercent)
                ->color($jumlahTagihanBelumLunas > 0 ? 'danger' : 'success')
                ->url(TagihanBrand::getUrl()),

            Stat::make('Sisa Stok Artikel', number_format($totalSisaStok, 0, ',', '.') . ' pcs')
                ->description($jumlahVarianHabis > 0 ? "{$jumlahVarianHabis} varian stok habis" : 'Semua varian ada stok')
                ->descriptionIcon($jumlahVarianHabis > 0 ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle)
                ->icon(Heroicon::OutlinedArchiveBox)
                ->color($jumlahVarianHabis > 0 ? 'danger' : 'success')
                ->url(StokArtikel::getUrl()),
        ];
    }

    /**
     * Pakai ArtikelVariant::scopeWithSisaStok() (agregat lewat subquery dalam 1 query,
     * tanpa N+1) + rumus tunggal hitungSisaStokDari() -- sama persis dengan yang dipakai
     * App\Filament\Pages\StokArtikel, termasuk komponen penyesuaian stok manual & hasil
     * opname. Stok dilacak per VARIAN (warna+ukuran).
     *
     * @return array{0: int, 1: int} [total sisa stok semua varian, jumlah varian stok habis]
     */
    private function hitungRingkasanStok(): array
    {
        $variants = ArtikelVariant::query()->withSisaStok()->get();

        $totalSisaStok = 0;
        $jumlahVarianHabis = 0;

        foreach ($variants as $variant) {
            $sisaStok = ArtikelVariant::hitungSisaStokDari($variant);

            $totalSisaStok += $sisaStok;

            if ($sisaStok <= 0) {
                $jumlahVarianHabis++;
            }
        }

        return [$totalSisaStok, $jumlahVarianHabis];
    }
}
