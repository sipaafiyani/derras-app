<?php

namespace App\Filament\Resources\Pembayarans\Tables;

use App\Models\Brand;
use App\Models\Pembayaran;
use App\Support\Angka;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PembayaransTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('nomor_kwitansi')
                    ->label('Nomor Kwitansi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tanggal_bayar')
                    ->date()
                    ->sortable(),
                // Pembayaran menyasar SATU dari dua target yang saling eksklusif (lihat
                // App\Models\Pembayaran::booted()): invoice tunggal (invoice_brand_id, alur
                // LAMA) atau batch TagihanBrandRecord (tagihan_brand_id, alur BARU) --
                // kolom "Tagihan"/"Brand" di sini digabung supaya tetap informatif utk
                // keduanya, bukan kosong melompong utk baris batch (dulu cuma baca
                // invoiceBrand.*, selalu null utk baris batch).
                TextColumn::make('tagihan_label')
                    ->label('Tagihan')
                    ->state(fn (Pembayaran $record): string => $record->invoice_brand_id
                        ? $record->invoiceBrand->nomor_tagihan
                        : 'Batch #' . $record->tagihan_brand_id)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereHas('invoiceBrand', fn (Builder $q) => $q->where('nomor_tagihan', 'like', "%{$search}%"))),
                TextColumn::make('brand_label')
                    ->label('Brand')
                    ->state(fn (Pembayaran $record): ?string => $record->invoice_brand_id
                        ? $record->invoiceBrand->brand->nama_brand
                        : $record->tagihanBrand?->brand?->nama_brand),
                TextColumn::make('mode')
                    ->label('Mode')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'nominal' => 'Nominal',
                        default => 'Per Item',
                    })
                    ->color(fn (string $state): string => $state === 'nominal' ? 'info' : 'gray'),
                TextColumn::make('total_qty')
                    ->label('Total Qty Dibayar')
                    ->state(fn (Pembayaran $record): int => $record->total_qty)
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd(),
                TextColumn::make('total_nominal')
                    ->label('Total Nominal')
                    ->state(fn (Pembayaran $record): float => $record->total_nominal)
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd(),
                TextColumn::make('metode_bayar')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'transfer' => 'Transfer',
                        'cash' => 'Cash',
                        default => 'Lainnya',
                    }),
            ])
            ->defaultSort('tanggal_bayar', 'desc')
            ->filters([
                SelectFilter::make('invoice_brand_id')
                    ->label('Tagihan')
                    ->relationship('invoiceBrand', 'nomor_tagihan')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('brand')
                    ->label('Brand')
                    ->options(fn (): array => Brand::query()->orderBy('nama_brand')->pluck('nama_brand', 'id')->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! $value) {
                            return $query;
                        }

                        // Dicek lewat KEDUA jalur brand -- invoiceBrand (alur LAMA) MAUPUN
                        // tagihanBrand (alur BARU, batch) -- supaya filter Brand ini tetap
                        // menangkap Pembayaran batch, bukan cuma yang invoice_brand_id-nya
                        // langsung terisi.
                        return $query->where(
                            fn (Builder $q) => $q
                                ->whereHas('invoiceBrand', fn (Builder $q2) => $q2->where('brand_id', $value))
                                ->orWhereHas('tagihanBrand', fn (Builder $q2) => $q2->where('brand_id', $value)),
                        );
                    }),
                SelectFilter::make('metode_bayar')
                    ->options([
                        'transfer' => 'Transfer',
                        'cash' => 'Cash',
                        'lainnya' => 'Lainnya',
                    ]),
                SelectFilter::make('mode')
                    ->label('Mode Pembayaran')
                    ->options([
                        'per_item' => 'Per Item',
                        'nominal' => 'Nominal',
                    ]),
                Filter::make('tanggal_bayar')
                    ->schema([
                        DatePicker::make('dari_tanggal')
                            ->label('Dari Tanggal'),
                        DatePicker::make('sampai_tanggal')
                            ->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['dari_tanggal'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('tanggal_bayar', '>=', $date),
                            )
                            ->when(
                                $data['sampai_tanggal'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('tanggal_bayar', '<=', $date),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['dari_tanggal'] ?? null) {
                            $indicators[] = 'Dari ' . Carbon::parse($data['dari_tanggal'])->translatedFormat('d M Y');
                        }

                        if ($data['sampai_tanggal'] ?? null) {
                            $indicators[] = 'Sampai ' . Carbon::parse($data['sampai_tanggal'])->translatedFormat('d M Y');
                        }

                        return $indicators;
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                // ->url() (bukan ->action()/wire:click) supaya Filament merender ini
                // sebagai anchor <a href target="_blank"> sungguhan -- PDF benar-benar buka
                // tab baru & bisa langsung Ctrl+P. Sengaja disediakan juga di sini (bukan
                // cuma di PembayaranRelationManager) supaya bisa cetak ulang kapan saja dari
                // laporan arus kas tanpa perlu buka InvoiceBrand-nya dulu.
                Action::make('cetakKwitansi')
                    ->label('Cetak kwitansi')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (Pembayaran $record): string => route('laporan.kwitansi-pembayaran.cetak', $record))
                    ->openUrlInNewTab(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // Tidak ada guard alasanTidakBisaDihapus() -- pembayaran_details cascade
                    // on delete, tidak ada dependent lain yang menahan penghapusan Pembayaran.
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
