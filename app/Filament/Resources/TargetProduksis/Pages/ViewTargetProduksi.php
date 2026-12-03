<?php

namespace App\Filament\Resources\TargetProduksis\Pages;

use App\Filament\Resources\TargetProduksis\TargetProduksiResource;
use App\Models\TargetProduksi;
use App\Support\Angka;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ViewTargetProduksi extends ViewRecord
{
    protected static string $resource = TargetProduksiResource::class;

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Target Produksi')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('artikelVariant.nama_lengkap')
                            ->label('Artikel'),
                        TextEntry::make('status')
                            ->badge()
                            ->color(fn (string $state): string => $state === 'selesai' ? 'success' : 'warning'),
                        TextEntry::make('sumber')
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'otomatis_pesanan' => 'Otomatis dari Pesanan',
                                default => 'Manual',
                            }),
                        TextEntry::make('jumlah_target')
                            ->formatStateUsing(fn ($state): ?string => Angka::format($state)),
                        TextEntry::make('jumlah_terpenuhi')
                            ->state(fn (TargetProduksi $record): int => $record->jumlah_terpenuhi)
                            ->formatStateUsing(fn ($state): ?string => Angka::format($state)),
                        TextEntry::make('sisa_target')
                            ->state(fn (TargetProduksi $record): int => $record->sisa_target)
                            ->formatStateUsing(fn ($state): ?string => Angka::format($state)),
                        TextEntry::make('pesanan.brand.nama_brand')
                            ->label('Dari Pesanan')
                            ->placeholder('-')
                            ->formatStateUsing(
                                fn (TargetProduksi $record): ?string => $record->pesanan
                                    ? $record->pesanan->brand->nama_brand . ' — '
                                        . \Illuminate\Support\Carbon::parse($record->pesanan->tanggal_pesan)->translatedFormat('d M Y')
                                    : null,
                            ),
                        TextEntry::make('catatan')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),

                // Tabel estimasi bahan baku (dari TargetProduksi::getEstimasiBahanDibutuhkan())
                // dirender lewat blade partial custom -- bukan RepeatableEntry -- karena
                // butuh highlight kondisional per baris (sisa stok < estimasi dibutuhkan)
                // yang lebih gampang diekspresikan sebagai HTML biasa, sama seperti pola
                // tabel custom yang sudah dipakai di halaman laporan lain (RekapGaji dkk).
                View::make('filament.resources.target-produksis.estimasi-bahan')
                    ->viewData(fn (TargetProduksi $record): array => [
                        'estimasi' => $record->getEstimasiBahanDibutuhkan(),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
