<?php

namespace App\Filament\Resources\PenyesuaianStoks\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\PenyesuaianStok;
use App\Support\ArtikelVariantCascade;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class PenyesuaianStokForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Penyesuaian Stok')
                    ->columns(2)
                    ->schema([
                        DatePicker::make('tanggal')
                            ->default(now())
                            ->required(),
                        Select::make('arah')
                            ->options([
                                'masuk' => 'Stok Masuk (+)',
                                'keluar' => 'Stok Keluar (−)',
                            ])
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('kategori', null)),

                        // Empat Select berjenjang: Brand -> Artikel -> Warna -> Ukuran.
                        // Langkah "Brand" di depan cuma mempersempit daftar Artikel (tidak
                        // disimpan -- brand sudah melekat di artikel). Sisanya pola sama
                        // persis dengan ProduksiHarianForm/ProduksiEksternalForm (lihat
                        // catatan lengkap kenapa cascade dipakai di
                        // ArtikelVariant::getNamaLengkapAttribute()).
                        Select::make('brand_filter_id')
                            ->label('Brand')
                            ->options(fn (): array => Brand::query()->orderBy('nama_brand')->pluck('nama_brand', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?PenyesuaianStok $record) {
                                if ($record?->artikel_variant_id) {
                                    $component->state($record->artikelVariant->artikel->brand_id);
                                }
                            })
                            ->afterStateUpdated(function (Set $set) {
                                $set('artikel_id_filter', null);
                                $set('warna_filter_id', null);
                                $set('artikel_variant_id', null);
                            }),
                        Select::make('artikel_id_filter')
                            ->label('Artikel')
                            ->options(fn (Get $get): array => Artikel::query()
                                ->when($get('brand_filter_id'), fn ($query, $brandId) => $query->where('brand_id', $brandId))
                                ->orderBy('nama_artikel')
                                ->pluck('nama_artikel', 'id')
                                ->all())
                            ->disabled(fn (Get $get): bool => blank($get('brand_filter_id')))
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?PenyesuaianStok $record) {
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

                                return $artikelId ? ArtikelVariantCascade::opsiWarna((int) $artikelId) : [];
                            })
                            ->disabled(fn (Get $get): bool => blank($get('artikel_id_filter')))
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?PenyesuaianStok $record) {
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
                                    ->sortBy(fn (ArtikelVariant $variant): string => sprintf('%05d-%s', $variant->ukuran->urutan ?? PHP_INT_MAX, $variant->ukuran->nama_ukuran))
                                    ->mapWithKeys(fn (ArtikelVariant $variant): array => [$variant->id => $variant->ukuran->nama_ukuran])
                                    ->all();
                            })
                            ->disabled(fn (Get $get): bool => blank($get('warna_filter_id')))
                            ->searchable()
                            ->live()
                            ->required(),

                        Select::make('kategori')
                            ->options(fn (Get $get): array => match ($get('arah')) {
                                'masuk' => array_combine(PenyesuaianStok::KATEGORI_MASUK, PenyesuaianStok::KATEGORI_MASUK),
                                'keluar' => array_combine(PenyesuaianStok::KATEGORI_KELUAR, PenyesuaianStok::KATEGORI_KELUAR),
                                default => [],
                            })
                            ->required()
                            ->disabled(fn (Get $get): bool => blank($get('arah')))
                            ->helperText('Kategori "Koreksi Opname" dibuat otomatis lewat menu Stok Opname, tidak diinput di sini.'),
                        AngkaInput::make('jumlah_pcs')
                            ->label('Jumlah (pcs)')
                            ->required()
                            ->rule(static function (): \Closure {
                                return static function (string $attribute, $value, \Closure $fail): void {
                                    if (filled($value) && (int) \App\Support\Angka::parse($value) < 1) {
                                        $fail('Jumlah harus minimal 1 pcs.');
                                    }
                                };
                            })
                            ->helperText('Selalu angka positif — arah (+/−) ditentukan di field "Arah".'),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
