<?php

namespace App\Filament\Resources\InvoiceVendors\Schemas;

use App\Models\InvoiceVendor;
use App\Models\InvoiceVendorDetail;
use App\Support\Angka;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class InvoiceVendorInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Tagihan')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('nomor')
                            ->label('Nomor'),
                        TextEntry::make('subkontraktor.nama_konveksi')
                            ->label('Vendor'),
                        TextEntry::make('tanggal_tagihan')
                            ->date(),
                        TextEntry::make('status_pembayaran')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (InvoiceVendor $record): string => match ($record->status_pembayaran) {
                                'dibatalkan' => 'Dibatalkan',
                                'lunas' => 'Lunas',
                                'sebagian_dibayar' => 'Sebagian Dibayar',
                                default => 'Belum Dibayar',
                            })
                            ->color(fn (InvoiceVendor $record): string => match ($record->status_pembayaran) {
                                'dibatalkan' => 'gray',
                                'lunas' => 'success',
                                'sebagian_dibayar' => 'warning',
                                default => 'danger',
                            }),
                        TextEntry::make('total_tagihan')
                            ->label('Total Tagihan')
                            ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state)),
                        TextEntry::make('total_dibayar')
                            ->label('Total Dibayar')
                            ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state)),
                        TextEntry::make('sisa_tagihan')
                            ->label('Sisa Tagihan')
                            ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state)),
                        TextEntry::make('keterangan')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),

                Section::make('Detail Artikel yang Ditagih')
                    ->schema([
                        RepeatableEntry::make('details')
                            ->hiddenLabel()
                            ->columns(6)
                            ->schema([
                                TextEntry::make('artikelVariant.nama_lengkap')
                                    ->label('Artikel'),
                                TextEntry::make('produksiEksternal.tanggal')
                                    ->label('Tanggal Kirim')
                                    ->date(),
                                TextEntry::make('qty')
                                    ->label('Qty')
                                    ->formatStateUsing(fn ($state): ?string => Angka::format($state)),
                                TextEntry::make('qty_dibayar')
                                    ->label('Qty Dibayar')
                                    ->formatStateUsing(fn ($state): ?string => Angka::format($state)),
                                TextEntry::make('subtotal')
                                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state)),
                                TextEntry::make('status_baris')
                                    ->label('Status')
                                    ->state(fn (InvoiceVendorDetail $record): string => $record->status_lunas ? 'Lunas' : 'Belum Lunas')
                                    ->badge()
                                    ->color(fn (string $state): string => $state === 'Lunas' ? 'success' : 'warning'),
                            ]),
                    ]),
            ]);
    }
}
