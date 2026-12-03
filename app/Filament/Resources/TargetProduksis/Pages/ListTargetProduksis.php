<?php

namespace App\Filament\Resources\TargetProduksis\Pages;

use App\Filament\Resources\TargetProduksis\TargetProduksiResource;
use App\Models\TargetProduksi;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;

class ListTargetProduksis extends ListRecords
{
    protected static string $resource = TargetProduksiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->buatDariKebutuhanProduksiAction(),
            CreateAction::make(),
        ];
    }

    /**
     * Modal pick-one-artikel dari TargetProduksi::getArtikelKekuranganProduksi(). Begitu
     * user pilih satu artikel, jumlah_target di-prefill dari angka kekurangannya, sumber
     * dikunci 'otomatis_pesanan', dan pesanan_id ikut dari hasil query itu (null kalau
     * kekurangannya gabungan dari beberapa pesanan sekaligus -- lihat catatan lengkap di
     * TargetProduksi::getArtikelKekuranganProduksi()).
     */
    protected function buatDariKebutuhanProduksiAction(): Action
    {
        return Action::make('buatDariKebutuhanProduksi')
            ->label('Buat dari Kebutuhan Produksi')
            ->color('gray')
            ->schema(function (): array {
                $kebutuhan = TargetProduksi::getArtikelKekuranganProduksi();

                if ($kebutuhan->isEmpty()) {
                    return [
                        Placeholder::make('kosong')
                            ->hiddenLabel()
                            ->content('Tidak ada artikel dengan kekurangan produksi dari pesanan aktif saat ini.'),
                    ];
                }

                return [
                    Select::make('artikel_variant_id')
                        ->label('Artikel dengan Kekurangan')
                        ->options($kebutuhan->mapWithKeys(
                            fn (object $baris): array => [$baris->artikel_variant_id => "{$baris->nama_lengkap} — kekurangan {$baris->kekurangan} pcs"],
                        ))
                        ->searchable()
                        ->live()
                        ->required(),
                    Placeholder::make('info_kekurangan')
                        ->label('Jumlah Target yang Akan Dibuat')
                        ->content(function (Get $get) use ($kebutuhan): string {
                            $baris = $kebutuhan->firstWhere('artikel_variant_id', $get('artikel_variant_id'));

                            return $baris ? "{$baris->kekurangan} pcs" : '-';
                        }),
                ];
            })
            ->action(function (array $data): void {
                $kebutuhan = TargetProduksi::getArtikelKekuranganProduksi();
                $baris = $kebutuhan->firstWhere('artikel_variant_id', $data['artikel_variant_id'] ?? null);

                if (! $baris) {
                    Notification::make()
                        ->title('Data kekurangan sudah berubah, coba lagi.')
                        ->warning()
                        ->send();

                    return;
                }

                TargetProduksi::create([
                    'artikel_variant_id' => $baris->artikel_variant_id,
                    'jumlah_target' => $baris->kekurangan,
                    'sumber' => 'otomatis_pesanan',
                    'pesanan_id' => $baris->pesanan_id,
                    'status' => 'aktif',
                ]);

                Notification::make()
                    ->title("Target produksi untuk \"{$baris->nama_lengkap}\" berhasil dibuat ({$baris->kekurangan} pcs).")
                    ->success()
                    ->send();
            })
            ->modalSubmitActionLabel('Buat Target')
            ->visible(fn (): bool => TargetProduksi::getArtikelKekuranganProduksi()->isNotEmpty());
    }
}
