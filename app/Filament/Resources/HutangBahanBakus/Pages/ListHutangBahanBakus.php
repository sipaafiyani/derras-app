<?php

namespace App\Filament\Resources\HutangBahanBakus\Pages;

use App\Filament\Resources\HutangBahanBakus\HutangBahanBakuResource;
use App\Filament\Resources\HutangBahanBakus\Widgets\HutangBahanBakuRingkasanWidget;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

class ListHutangBahanBakus extends ListRecords
{
    protected static string $resource = HutangBahanBakuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            // Modal pilih rentang tanggal (opsional, boleh dikosongkan = cetak semua) lalu
            // buka PDF di TAB BARU. TIDAK bisa pakai ->url() bawaan Filament di sini --
            // ->url() SENGAJA diabaikan Filament begitu action punya ->schema() (modal),
            // lihat Filament\Actions\Concerns\CanOpenUrl::getUrl() (return null kalau
            // hasModal()) -- makanya buka tab baru dipicu manual lewat $this->js() (Livewire
            // v3/v4 native, push script ke browser setelah action selesai), BUKAN
            // redirect()/return url string yang akan menavigasi TAB YANG SAMA menjauh dari
            // halaman List.
            Action::make('cetakPdf')
                ->label('Cetak PDF')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->schema([
                    DatePicker::make('tanggal_mulai')
                        ->label('Tanggal Mulai')
                        ->nullable()
                        ->helperText('Kosongkan untuk cetak semua data dari awal.'),
                    // BUKAN ->afterOrEqual('tanggal_mulai') -- resolusi state path relatif
                    // bawaan helper itu tidak terbukti reliable di dalam schema modal Action
                    // (beda dari form Page/Resource biasa yang punya statePath('data')
                    // konsisten) -- terbukti lolos validasi begitu saja di temp test
                    // meskipun tanggal_selesai < tanggal_mulai. Closure ->rule() + Get
                    // eksplisit di sini sepenuhnya di bawah kendali sendiri, tidak
                    // bergantung asumsi soal struktur state path Action.
                    DatePicker::make('tanggal_selesai')
                        ->label('Tanggal Selesai')
                        ->nullable()
                        ->rule(function (Get $get): Closure {
                            return function (string $attribute, $value, Closure $fail) use ($get) {
                                $tanggalMulai = $get('tanggal_mulai');

                                if ($tanggalMulai && $value && Carbon::parse($value)->lt(Carbon::parse($tanggalMulai))) {
                                    $fail('Tanggal Selesai tidak boleh sebelum Tanggal Mulai.');
                                }
                            };
                        })
                        ->helperText('Kosongkan untuk cetak sampai data terbaru.'),
                ])
                ->modalHeading('Cetak Kartu Hutang Bahan Baku')
                ->modalSubmitActionLabel('Cetak')
                ->action(function (array $data) {
                    // array_filter() membuang key yang null -- supaya query string bersih
                    // (tanpa 'tanggal_mulai=&tanggal_selesai=') saat dikosongkan, konsisten
                    // dengan HutangBahanBakuPdfController yang menerima keduanya 'nullable'.
                    $url = route('laporan.hutang-bahan-baku.cetak', array_filter([
                        'tanggal_mulai' => $data['tanggal_mulai'] ?? null,
                        'tanggal_selesai' => $data['tanggal_selesai'] ?? null,
                    ]));

                    $this->js("window.open(" . json_encode($url) . ", '_blank')");
                }),
        ];
    }

    // Widget ringkasan "Sisa Hutang Saat Ini" tampil DI ATAS tabel -- lihat dokblok
    // HutangBahanBakuRingkasanWidget kenapa didaftarkan di sini (bukan AdminPanelProvider).
    protected function getHeaderWidgets(): array
    {
        return [
            HutangBahanBakuRingkasanWidget::class,
        ];
    }
}
