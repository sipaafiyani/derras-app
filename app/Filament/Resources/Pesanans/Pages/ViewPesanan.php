<?php

namespace App\Filament\Resources\Pesanans\Pages;

use App\Filament\Resources\Pesanans\PesananResource;
use App\Models\Pesanan;
use App\Models\PesananDetail;
use App\Support\Angka;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewPesanan extends ViewRecord
{
    protected static string $resource = PesananResource::class;

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pesanan')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('nomor_po_brand')
                            ->label('Nomor PO Brand')
                            ->placeholder('-'),
                        TextEntry::make('brand.nama_brand')
                            ->label('Brand'),
                        TextEntry::make('tanggal_pesan')
                            ->date(),
                        TextEntry::make('status_otomatis')
                            ->label('Status')
                            ->badge()
                            ->state(fn (Pesanan $record): string => $record->getStatusOtomatis())
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'selesai' => 'Selesai',
                                'sebagian_terkirim' => 'Sebagian Terkirim',
                                default => 'Pending',
                            })
                            ->color(fn (string $state): string => match ($state) {
                                'selesai' => 'success',
                                'sebagian_terkirim' => 'warning',
                                default => 'gray',
                            }),
                        TextEntry::make('dokumen_po')
                            ->label('Dokumen PO')
                            ->placeholder('-')
                            ->formatStateUsing(fn (?string $state): string => $state ? 'Ada lampiran' : '-')
                            ->url(fn (Pesanan $record): ?string => $record->dokumen_po ? \Illuminate\Support\Facades\Storage::url($record->dokumen_po) : null)
                            ->openUrlInNewTab(),
                        TextEntry::make('catatan')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),

                Section::make('Item Pesanan')
                    ->schema([
                        RepeatableEntry::make('details')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('artikelVariant.nama_lengkap')
                                    ->label('Artikel'),
                                TextEntry::make('jumlah_dipesan')
                                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                                    ->suffix(' pcs'),
                                TextEntry::make('jumlah_terkirim')
                                    ->state(fn (PesananDetail $record): int => $record->jumlah_terkirim)
                                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                                    ->suffix(' pcs'),
                                TextEntry::make('sisa_dipesan')
                                    ->state(fn (PesananDetail $record): int => $record->sisa_dipesan)
                                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                                    ->suffix(' pcs'),
                            ]),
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
