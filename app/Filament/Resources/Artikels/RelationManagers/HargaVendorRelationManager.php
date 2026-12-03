<?php

namespace App\Filament\Resources\Artikels\RelationManagers;

use App\Filament\Forms\Components\AngkaInput;
use App\Models\SubkontraktorArtikelHarga;
use App\Support\Angka;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * "Harga Vendor" dilihat dari sisi ARTIKEL -- SENGAJA REUSE tabel subkontraktor_artikel_harga
 * yang sudah ada (model App\Models\SubkontraktorArtikelHarga), BUKAN tabel baru. Pintu masuk
 * KEDUA ke tabel yang sama, sisi pertama ada di
 * App\Filament\Resources\Subkontraktors\RelationManagers\SubkontraktorArtikelHargasRelationManager
 * (dari halaman Vendor, pilih Artikel) -- di sini kebalikannya (dari halaman Artikel, pilih
 * Vendor). Data yang diinput/diedit dari kedua sisi otomatis sinkron (baris fisik yang sama
 * di DB), dan tetap kepakai apa adanya oleh "Kiriman Vendor" (ProduksiEksternalResource) &
 * "Rekap Pembayaran Vendor" -- TIDAK ADA migration baru, TIDAK ADA tabel/model baru.
 */
class HargaVendorRelationManager extends RelationManager
{
    protected static string $relationship = 'subkontraktorArtikelHarga';

    protected static ?string $title = 'Harga Vendor';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('subkontraktor_id')
                    ->label('Vendor')
                    ->relationship('subkontraktor', 'nama_konveksi')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->required(),
                AngkaInput::rupiah('harga_beli_per_pcs')
                    ->label('Harga per pcs')
                    ->required(),
                DatePicker::make('berlaku_mulai')
                    ->default(now())
                    ->live()
                    ->required()
                    // Cek duplikasi (subkontraktor_id, artikel_id, berlaku_mulai) -- reuse
                    // SubkontraktorArtikelHarga::alasanDuplikat(), sumber kebenaran yang
                    // sama dipakai dari sisi Vendor juga (lihat dokblok kelas ini). Belum
                    // ada validasi seperti ini sebelumnya di RelationManager sisi Vendor --
                    // dilaporkan terpisah, di luar scope penambahan ini (tidak mengubah
                    // file itu).
                    ->rule(function (Get $get, ?SubkontraktorArtikelHarga $record): Closure {
                        return function (string $attribute, $value, Closure $fail) use ($get, $record) {
                            $alasan = SubkontraktorArtikelHarga::alasanDuplikat(
                                $get('subkontraktor_id') ? (int) $get('subkontraktor_id') : null,
                                $this->getOwnerRecord()->id,
                                $value,
                                $record?->id,
                            );

                            if ($alasan !== null) {
                                $fail($alasan);
                            }
                        };
                    }),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('berlaku_mulai')
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('subkontraktor.nama_konveksi')
                    ->label('Vendor')
                    ->searchable(),
                TextColumn::make('harga_beli_per_pcs')
                    ->label('Harga per pcs')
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
            // Terbaru dulu -- pola sama dengan tabel lain di project ini.
            ->defaultSort('berlaku_mulai', 'desc')
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
