<?php

namespace App\Filament\Resources\PembayaranVendors\Schemas;

use App\Models\PembayaranVendor;
use App\Support\Angka;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PembayaranVendorInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pembayaran')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('invoiceVendor.nomor')
                            ->label('Invoice'),
                        TextEntry::make('invoiceVendor.subkontraktor.nama_konveksi')
                            ->label('Vendor'),
                        TextEntry::make('tanggal_bayar')
                            ->date(),
                        TextEntry::make('mode')
                            ->label('Mode Pembayaran')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'nominal' => 'Nominal',
                                default => 'Per Item',
                            })
                            ->color(fn (string $state): string => $state === 'nominal' ? 'info' : 'gray'),
                        TextEntry::make('metode_bayar')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'transfer' => 'Transfer',
                                'cash' => 'Cash',
                                default => 'Lainnya',
                            }),
                        TextEntry::make('total_qty')
                            ->label('Total Qty Dibayar')
                            ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                            ->suffix(' pcs')
                            ->visible(fn (PembayaranVendor $record): bool => $record->mode === 'per_item'),
                        TextEntry::make('total_nominal')
                            ->label('Total Nominal')
                            ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state)),
                        TextEntry::make('createdBy.name')
                            ->label('Dibuat oleh')
                            ->placeholder('-'),
                        TextEntry::make('bukti_transfer')
                            ->label('Bukti Transfer')
                            ->placeholder('-'),
                        TextEntry::make('keterangan')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),

                Section::make('Alokasi Pembayaran')
                    ->visible(fn (PembayaranVendor $record): bool => $record->mode === 'per_item')
                    ->schema([
                        RepeatableEntry::make('details')
                            ->hiddenLabel()
                            ->columns(3)
                            ->schema([
                                TextEntry::make('invoiceVendorDetail.artikelVariant.nama_lengkap')
                                    ->label('Artikel'),
                                TextEntry::make('qty')
                                    ->label('Qty Dibayar')
                                    ->formatStateUsing(fn ($state): ?string => Angka::format($state)),
                                TextEntry::make('nominal')
                                    ->label('Nominal')
                                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state)),
                            ]),
                    ]),
            ]);
    }
}
