<?php

namespace App\Filament\Resources\TagihanBrandRecords\Schemas;

use App\Models\InvoiceBrand;
use App\Models\TagihanBrandRecord;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TagihanBrandRecordInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Tagihan Batch')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('brand.nama_brand')
                            ->label('Brand'),
                        TextEntry::make('tanggal_buat')
                            ->label('Tanggal Dibuat')
                            ->date(),
                        TextEntry::make('status_otomatis')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'lunas' => 'Lunas',
                                'sebagian' => 'Sebagian Dibayar',
                                default => 'Belum Dibayar',
                            })
                            ->color(fn (string $state): string => match ($state) {
                                'lunas' => 'success',
                                'sebagian' => 'warning',
                                default => 'danger',
                            }),
                        TextEntry::make('jumlah_invoice')
                            ->label('Jumlah Invoice')
                            ->state(fn (TagihanBrandRecord $record): int => $record->invoices()->count())
                            ->suffix(' invoice'),
                        TextEntry::make('total_tagihan_invoice')
                            ->label('Total Tagihan')
                            ->money('IDR'),
                        TextEntry::make('total_dibayar')
                            ->label('Total Dibayar')
                            ->money('IDR'),
                        TextEntry::make('sisa_belum_dibayar')
                            ->label('Sisa Belum Dibayar')
                            ->money('IDR'),
                        TextEntry::make('catatan')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),

                Section::make('Invoice yang Digabung')
                    ->schema([
                        RepeatableEntry::make('invoices')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('nomor_tagihan')
                                    ->label('Nomor Tagihan'),
                                TextEntry::make('tanggal_tagihan')
                                    ->date(),
                                TextEntry::make('total_nilai_tagihan')
                                    ->label('Nilai Tagihan')
                                    ->state(fn (InvoiceBrand $record): float => $record->total_nilai_tagihan)
                                    ->money('IDR'),
                                TextEntry::make('sisa_tagihan')
                                    ->label('Sisa (per Invoice)')
                                    ->state(fn (InvoiceBrand $record): float => $record->sisa_tagihan)
                                    ->money('IDR')
                                    // Catatan lama di sini ("bisa berbeda dari sisa batch kalau
                                    // ada pembayaran Mode Nominal langsung ke batch") sudah
                                    // TIDAK berlaku lagi -- Pembayaran Mode Nominal tingkat
                                    // batch sekarang dialokasikan FIFO otomatis ke invoice
                                    // anggotanya (lihat PembayaranBatchAlokasi), jadi sisa per
                                    // invoice ini SELALU konsisten dengan sisa batch di atas
                                    // (batch = SUM sisa seluruh anggota, sama-sama didelegasikan
                                    // dari accessor InvoiceBrand yang sama).
                                    ->helperText('Sisa tagihan invoice ini secara individual.'),
                            ]),
                    ]),
            ]);
    }
}
