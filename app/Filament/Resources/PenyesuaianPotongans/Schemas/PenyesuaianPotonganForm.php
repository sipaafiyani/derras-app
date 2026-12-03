<?php

namespace App\Filament\Resources\PenyesuaianPotongans\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\PenyesuaianPotongan;
use App\Support\Angka;
use App\Support\ArtikelVariantCascade;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Modul Cutting & Sablon, Tahap 4 -- pola sama persis dengan PenyesuaianStokForm, tambah
 * 1 Select "jenis_stok" (Hasil Cutting/Hasil Sablon) yang menentukan layer mana yang
 * disesuaikan.
 */
class PenyesuaianPotonganForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Penyesuaian Stok Potongan')
                    ->columns(2)
                    ->schema([
                        Select::make('jenis_stok')
                            ->label('Jenis Stok')
                            ->options(PenyesuaianPotongan::JENIS_STOK)
                            ->required()
                            ->live(),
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

                        Select::make('brand_filter_id')
                            ->label('Brand')
                            ->options(fn (): array => Brand::query()->orderBy('nama_brand')->pluck('nama_brand', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?PenyesuaianPotongan $record) {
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
                            ->afterStateHydrated(function (Select $component, ?PenyesuaianPotongan $record) {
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
                            ->afterStateHydrated(function (Select $component, ?PenyesuaianPotongan $record) {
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
                                'masuk' => array_combine(PenyesuaianPotongan::KATEGORI_MASUK, PenyesuaianPotongan::KATEGORI_MASUK),
                                'keluar' => array_combine(PenyesuaianPotongan::KATEGORI_KELUAR, PenyesuaianPotongan::KATEGORI_KELUAR),
                                default => [],
                            })
                            ->required()
                            ->disabled(fn (Get $get): bool => blank($get('arah')))
                            ->helperText('Kategori "Koreksi Opname" dibuat otomatis lewat menu Stok Opname Potongan, tidak diinput di sini.'),
                        AngkaInput::make('jumlah_pcs')
                            ->label('Jumlah (pcs)')
                            ->required()
                            ->rule(static function (): Closure {
                                return static function (string $attribute, $value, Closure $fail): void {
                                    if (filled($value) && (int) Angka::parse($value) < 1) {
                                        $fail('Jumlah harus minimal 1 pcs.');
                                    }
                                };
                            })
                            ->helperText('Selalu angka positif — arah (+/−) ditentukan di field "Arah".'),
                        Placeholder::make('sisa_stok_info')
                            ->label('Sisa Saat Ini')
                            ->content(function (Get $get): string {
                                $variant = ArtikelVariant::find($get('artikel_variant_id'));

                                if (! $variant) {
                                    return '-';
                                }

                                $sisa = $get('jenis_stok') === 'hasil_sablon'
                                    ? $variant->sisa_stok_hasil_sablon
                                    : $variant->sisa_stok_hasil_cutting;

                                return Angka::format($sisa) . ' pcs';
                            }),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
