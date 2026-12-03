<?php

namespace App\Filament\Resources\TargetProduksis\Schemas;

use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\TargetProduksi;
use App\Filament\Forms\Components\AngkaInput;
use App\Support\ArtikelVariantCascade;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class TargetProduksiForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // 'status' sengaja tidak jadi input -- selalu mulai 'aktif' saat create
                // (default kolom di migration), berubah otomatis lewat
                // TargetProduksi::updateStatusOtomatis() begitu ada produksi yang ditandai.
                Section::make('Informasi Target Produksi')
                    ->columns(2)
                    ->schema([
                        // Tiga Select berjenjang: Artikel -> Warna -> Ukuran -- lihat catatan
                        // lengkap pola ini di ProduksiHarianForm.
                        Select::make('artikel_id_filter')
                            ->label('Artikel')
                            ->options(fn (): array => Artikel::query()->orderBy('nama_artikel')->pluck('nama_artikel', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?TargetProduksi $record) {
                                if ($record?->artikel_variant_id) {
                                    $component->state($record->artikelVariant->artikel_id);
                                }
                            })
                            ->afterStateUpdated(function (Set $set) {
                                $set('warna_filter_id', null);
                                $set('artikel_variant_id', null);
                            }),
                        Select::make('warna_filter_id')
                            ->label('Warna')
                            ->options(function (Get $get): array {
                                $artikelId = $get('artikel_id_filter');

                                if (! $artikelId) {
                                    return [];
                                }

                                // Termasuk opsi semu "Tanpa Warna" kalau artikel ini punya
                                // varian dengan warna_id null (artikel "polos") -- lihat
                                // App\Support\ArtikelVariantCascade.
                                return ArtikelVariantCascade::opsiWarna((int) $artikelId);
                            })
                            ->disabled(fn (Get $get): bool => blank($get('artikel_id_filter')))
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?TargetProduksi $record) {
                                if ($record?->artikel_variant_id) {
                                    $component->state(ArtikelVariantCascade::warnaFilterValueDari($record->artikelVariant));
                                }
                            })
                            ->afterStateUpdated(fn (Set $set) => $set('artikel_variant_id', null)),
                        Select::make('artikel_variant_id')
                            ->label('Ukuran')
                            ->options(function (Get $get): array {
                                $artikelId = $get('artikel_id_filter');
                                $warnaId = $get('warna_filter_id');

                                if (! $artikelId || ! $warnaId) {
                                    return [];
                                }

                                return ArtikelVariantCascade::queryVarian((int) $artikelId, $warnaId)
                                    ->with('ukuran')
                                    ->get()
                                    // Urut LOGIS (S, M, L, XL) lewat Ukuran::urutan -- lihat
                                    // catatan yang sama di ProduksiHarianForm.
                                    ->sortBy(fn (ArtikelVariant $variant): string => sprintf('%05d-%s', $variant->ukuran->urutan ?? PHP_INT_MAX, $variant->ukuran->nama_ukuran))
                                    ->mapWithKeys(fn (ArtikelVariant $variant): array => [$variant->id => $variant->ukuran->nama_ukuran])
                                    ->all();
                            })
                            ->disabled(fn (Get $get): bool => blank($get('warna_filter_id')))
                            ->searchable()
                            ->live()
                            ->required(),
                        AngkaInput::make('jumlah_target')
                            ->required(),
                        Select::make('sumber')
                            ->options([
                                'manual' => 'Manual',
                                'otomatis_pesanan' => 'Otomatis dari Pesanan',
                            ])
                            ->default('manual')
                            ->live()
                            ->required(),
                        Select::make('pesanan_id')
                            ->label('Pesanan')
                            ->relationship(
                                name: 'pesanan',
                                titleAttribute: 'id',
                                // "Non-selesai" di sini merujuk ke kolom pesanans.status yang
                                // tersimpan (bukan Pesanan::getStatusOtomatis(), yang murni
                                // kalkulasi dan tidak otomatis sinkron dengan kolom status).
                                modifyQueryUsing: fn (Builder $query) => $query->where('status', '!=', 'selesai'),
                            )
                            ->getOptionLabelFromRecordUsing(
                                fn ($record): string => $record->brand->nama_brand . ' — '
                                    . \Illuminate\Support\Carbon::parse($record->tanggal_pesan)->translatedFormat('d M Y'),
                            )
                            ->searchable()
                            ->preload()
                            ->visible(fn (Get $get): bool => $get('sumber') === 'otomatis_pesanan')
                            ->required(fn (Get $get): bool => $get('sumber') === 'otomatis_pesanan'),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
