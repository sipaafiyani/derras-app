<?php

namespace App\Filament\Resources\InvoiceBrands\Schemas;

use App\Models\InvoiceBrand;
use App\Models\InvoiceBrandDetail;
use App\Support\Angka;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class InvoiceBrandInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Tagihan')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('nomor_tagihan')
                            ->label('Nomor Tagihan'),
                        TextEntry::make('brand.nama_brand')
                            ->label('Brand'),
                        TextEntry::make('tanggal_tagihan')
                            ->date(),
                        TextEntry::make('status_pembayaran')
                            ->label('Status')
                            ->badge()
                            // sudah_dibatalkan dicek dulu -- lihat catatan sama di
                            // InvoiceBrandsTable.
                            ->formatStateUsing(fn (InvoiceBrand $record): string => match (true) {
                                $record->sudah_dibatalkan => 'Dibatalkan',
                                $record->status_pembayaran === 'lunas' => 'Lunas',
                                $record->status_pembayaran === 'sebagian_dibayar' => 'Sebagian Dibayar',
                                default => 'Belum Dibayar',
                            })
                            ->color(fn (InvoiceBrand $record): string => match (true) {
                                $record->sudah_dibatalkan => 'gray',
                                $record->status_pembayaran === 'lunas' => 'success',
                                $record->status_pembayaran === 'sebagian_dibayar' => 'warning',
                                default => 'danger',
                            }),
                        TextEntry::make('sudah_ditagih')
                            ->label('Tergabung Batch')
                            ->badge()
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Sudah Tergabung' : 'Belum')
                            ->color(fn (bool $state): string => $state ? 'info' : 'gray'),
                        TextEntry::make('alasan_pembatalan')
                            ->label('Alasan Pembatalan')
                            ->visible(fn (InvoiceBrand $record): bool => $record->sudah_dibatalkan)
                            ->placeholder('-')
                            ->columnSpanFull(),
                        TextEntry::make('total_qty_tagihan')
                            ->label('Total Qty Ditagih')
                            ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                            ->suffix(' pcs'),
                        TextEntry::make('total_qty_dibayar')
                            ->label('Total Qty Dibayar (Mode Per Item)')
                            ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                            ->suffix(' pcs')
                            ->helperText('Cuma dari pembayaran Mode Per Item -- Mode Nominal tidak punya rincian qty per artikel.'),
                        TextEntry::make('total_nilai_tagihan')
                            ->label('Total Nilai Tagihan')
                            ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state)),
                        TextEntry::make('total_dibayar')
                            ->label('Total Nilai Dibayar')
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
                        RepeatableEntry::make('detail')
                            ->hiddenLabel()
                            ->columns(8)
                            ->schema([
                                TextEntry::make('artikelVariant.nama_lengkap')
                                    ->label('Artikel'),
                                TextEntry::make('pengirimanDetail.pengiriman.tanggal_kirim')
                                    ->label('Tanggal Kirim')
                                    ->date(),
                                TextEntry::make('qty')
                                    ->label('Qty Ditagih')
                                    ->formatStateUsing(fn ($state): ?string => Angka::format($state)),
                                // KOLOM BARU (fitur Retur Barang) -- qty yang sudah diretur
                                // dari baris ini, lihat InvoiceBrandDetail::getQtyReturAttribute().
                                TextEntry::make('qty_retur')
                                    ->label('Qty Retur')
                                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                                    ->color(fn (int $state): ?string => $state > 0 ? 'danger' : null),
                                TextEntry::make('qty_dibayar')
                                    ->label('Qty Dibayar')
                                    ->formatStateUsing(fn ($state): ?string => Angka::format($state)),
                                TextEntry::make('sisa_qty')
                                    ->label('Sisa Qty')
                                    ->formatStateUsing(fn ($state): ?string => Angka::format($state)),
                                // KOLOM BARU (fitur Retur Barang) -- subtotal asli (qty mentah
                                // x harga_satuan, TIDAK berubah) di-strikethrough kalau ada
                                // retur supaya kelihatan jelas angka itu sudah tidak berlaku
                                // lagi, subtotal_efektif ditampilkan berdampingan sebagai
                                // angka yang SEBENARNYA dipakai di total_nilai_tagihan.
                                TextEntry::make('subtotal')
                                    ->label('Subtotal Asli')
                                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                                    ->extraAttributes(fn (InvoiceBrandDetail $record): array => $record->qty_retur > 0
                                        ? ['style' => 'text-decoration: line-through; opacity: 0.6;']
                                        : []),
                                TextEntry::make('subtotal_efektif')
                                    ->label('Subtotal Efektif')
                                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                                    ->visible(fn (InvoiceBrandDetail $record): bool => $record->qty_retur > 0),
                                TextEntry::make('status_baris')
                                    ->label('Status')
                                    ->state(fn (InvoiceBrandDetail $record): string => $record->status_lunas ? 'Lunas' : 'Belum Lunas')
                                    ->badge()
                                    ->color(fn (string $state): string => $state === 'Lunas' ? 'success' : 'warning'),
                            ]),
                    ]),
            ]);
    }
}
