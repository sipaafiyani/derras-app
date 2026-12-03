<?php

namespace App\Filament\Resources\HutangBahanBakus\Widgets;

use App\Models\HutangBahanBakuTransaksi;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan "Sisa Hutang Saat Ini" yang tampil menonjol DI ATAS tabel List Kartu Hutang
 * Bahan Baku -- dipasang lewat ListHutangBahanBakus::getHeaderWidgets(), SENGAJA TIDAK
 * didaftarkan di AdminPanelProvider (beda dari App\Filament\Widgets\LaporanOverviewWidget
 * yang muncul di dashboard utama) -- widget ini cuma relevan di konteks halaman List
 * resource ini sendiri.
 */
class HutangBahanBakuRingkasanWidget extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $sisaHutang = HutangBahanBakuTransaksi::totalSisaHutangSaatIni();

        return [
            Stat::make('Sisa Hutang Saat Ini', 'Rp ' . number_format($sisaHutang, 0, ',', '.'))
                ->description('Akumulasi seluruh transaksi Barang Masuk dikurangi Pembayaran')
                ->descriptionIcon(Heroicon::OutlinedScale)
                ->icon(Heroicon::OutlinedBanknotes)
                ->color($sisaHutang > 0 ? 'danger' : 'success'),
        ];
    }
}
