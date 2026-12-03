<?php

namespace App\Filament\Resources\Artikels\Tables;

use App\Models\Artikel;
use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ArtikelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Eager load varian + warna/ukuran-nya sekali per halaman (bukan per baris) --
            // kolom Warna/Ukuran di bawah baca dari relasi yang sudah dimuat ini, supaya
            // tidak N+1 query (N artikel x 2 query relasi tiap kali tabel di-render).
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['variants.warna', 'variants.ukuran']))
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('brand.nama_brand')
                    ->label('Brand')
                    ->searchable(),
                TextColumn::make('nama_artikel')
                    ->searchable(),
                // Satu Artikel bisa punya banyak varian (warna+ukuran) sekaligus -- kolom ini
                // menampilkan daftar warna/ukuran UNIK yang dipakai artikel ini, bukan kolom
                // tunggal seperti dulu (sebelum warna/ukuran pindah jadi master data per
                // varian di ArtikelVariant).
                TextColumn::make('warna_list')
                    ->label('Warna')
                    ->state(fn (Artikel $record): string => $record->variants
                        ->pluck('warna.nama_warna')
                        ->filter()
                        ->unique()
                        ->sort()
                        ->implode(', ') ?: '-')
                    ->wrap(),
                TextColumn::make('ukuran_list')
                    ->label('Ukuran')
                    // Urutan LOGIS (S, M, L, XL, XXL) lewat Ukuran::urutan -- BUKAN
                    // ->sort() alfabetis biasa (yang salah secara makna: "L, M, S, XL").
                    // Ukuran dengan urutan NULL (custom, belum diberi angka) ditaruh
                    // paling akhir lewat sentinel PHP_INT_MAX, alfabetis sesama mereka
                    // sebagai fallback -- sama seperti Ukuran::scopeUrut(), tapi di sini
                    // diterapkan ke collection PHP (bukan query DB) karena $record->variants
                    // sudah di-eager-load duluan (lihat modifyQueryUsing() di atas, hindari
                    // N+1).
                    ->state(fn (Artikel $record): string => $record->variants
                        ->pluck('ukuran')
                        ->filter()
                        ->unique('id')
                        ->sortBy(fn ($ukuran): string => sprintf('%05d-%s', $ukuran->urutan ?? PHP_INT_MAX, $ukuran->nama_ukuran))
                        ->pluck('nama_ukuran')
                        ->implode(', ') ?: '-')
                    ->wrap(),
                TextColumn::make('upah_jahit_per_pcs')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('harga_jual_per_pcs')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('berlaku_mulai')
                    ->date()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('brand_id')
                    ->label('Brand')
                    ->relationship('brand', 'nama_brand')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            /** @var Collection<int, Artikel> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (Artikel $artikel): bool => $artikel->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian artikel tidak bisa dihapus')
                                    ->body(
                                        'Artikel berikut masih punya data terkait: '
                                        . $bermasalah->pluck('nama_artikel')->implode(', ')
                                        . '. Batalkan pilihan artikel tersebut lalu coba lagi.'
                                    )
                                    ->danger()
                                    ->send();

                                $action->halt();
                            }
                        }),
                ]),
            ]);
    }
}
