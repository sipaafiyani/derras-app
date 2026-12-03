<?php

namespace App\Filament\Resources\Pembayarans\Schemas;

use App\Models\Pembayaran;
use App\Models\PembayaranDetail;
use App\Support\Angka;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PembayaranInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pembayaran')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('nomor_kwitansi')
                            ->label('Nomor Kwitansi'),
                        // Dual-mode -- lihat catatan yang sama di PembayaransTable kenapa
                        // tidak langsung baca invoiceBrand.* polos (kosong utk Pembayaran
                        // batch/tagihan_brand_id).
                        TextEntry::make('tagihan_label')
                            ->label('Tagihan')
                            ->state(fn (Pembayaran $record): string => $record->invoice_brand_id
                                ? $record->invoiceBrand->nomor_tagihan
                                : 'Batch #' . $record->tagihan_brand_id),
                        TextEntry::make('brand_label')
                            ->label('Brand')
                            ->state(fn (Pembayaran $record): ?string => $record->invoice_brand_id
                                ? $record->invoiceBrand->brand->nama_brand
                                : $record->tagihanBrand?->brand?->nama_brand),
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
                            // Mode Nominal selalu 0 -- bayar sejumlah nominal langsung, tidak
                            // punya rincian qty per artikel sama sekali.
                            ->visible(fn (Pembayaran $record): bool => $record->mode === 'per_item'),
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

                // Cuma relevan utk Mode Per Item -- Mode Nominal tidak pernah punya baris
                // PembayaranDetail sama sekali (lihat Pembayaran::booted()), jadi Section ini
                // disembunyikan total daripada menampilkan tabel rincian kosong yang
                // membingungkan.
                Section::make('Alokasi Pembayaran')
                    ->visible(fn (Pembayaran $record): bool => $record->mode === 'per_item')
                    ->schema([
                        RepeatableEntry::make('details')
                            ->hiddenLabel()
                            ->columns(3)
                            ->schema([
                                // Dual-mode per baris -- alur LAMA (invoice_brand_detail_id,
                                // per-artikel) vs alur BARU (invoice_brand_id langsung,
                                // per-invoice dalam batch, lihat
                                // App\Filament\Schemas\PembayaranDetailBatchRepeater). Sama
                                // seperti percabangan di resources/views/pdf/kwitansi-pembayaran.blade.php.
                                TextEntry::make('artikel_label')
                                    ->label('Artikel / Invoice')
                                    ->state(fn (PembayaranDetail $record): string => $record->invoice_brand_detail_id
                                        ? $record->invoiceBrandDetail->artikelVariant->nama_lengkap
                                        : 'Invoice ' . $record->invoiceBrand->nomor_tagihan . ' (alokasi langsung)'),
                                TextEntry::make('qty_dibayar')
                                    ->label('Qty Dibayar')
                                    ->placeholder('-')
                                    ->formatStateUsing(fn (int $state): ?string => $state > 0 ? Angka::format($state) : null),
                                TextEntry::make('nominal_dibayar')
                                    ->label('Nominal')
                                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state)),
                            ]),
                    ]),
            ]);
    }
}
