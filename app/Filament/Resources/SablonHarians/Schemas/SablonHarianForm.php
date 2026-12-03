<?php

namespace App\Filament\Resources\SablonHarians\Schemas;

use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\Pegawai;
use App\Models\SablonHarian;
use App\Support\Angka;
use App\Support\ArtikelVariantCascade;
use App\Filament\Forms\Components\AngkaInput;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * Dipakai BARENG oleh Create & Edit (beda dari CuttingHarian/ProduksiHarian yang Create-nya
 * punya form() sendiri) -- SablonHarian murni 1 form = 1 record, tidak ada pola
 * header+repeater yang butuh handleRecordCreation() custom, jadi tidak ada risiko form
 * bercabang seperti jebakan yang didokumentasikan di CreateProduksiHarian.
 */
class SablonHarianForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Sablon Harian')
                    ->columns(2)
                    ->schema([
                        Select::make('pegawai_id')
                            ->relationship(
                                name: 'pegawai',
                                titleAttribute: 'nama',
                                modifyQueryUsing: fn (Builder $query) => $query->where('status', 'aktif')->where('role_kerja', 'sablon'),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Pegawai $record): string => filled($record->kode_pegawai)
                                ? "{$record->kode_pegawai} - {$record->nama}"
                                : $record->nama)
                            ->searchable(['kode_pegawai', 'nama'])
                            ->preload()
                            ->required(),
                        // Cascade Brand -> Artikel -> Warna -> Ukuran, pola sama persis
                        // dengan ProduksiHarianForm (lihat dokblok lengkap di sana).
                        Select::make('brand_id')
                            ->label('Brand')
                            ->options(fn (): array => Brand::query()->orderBy('nama_brand')->pluck('nama_brand', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?SablonHarian $record) {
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
                            ->options(function (Get $get): array {
                                $brandId = $get('brand_id');

                                if (! $brandId) {
                                    return [];
                                }

                                return Artikel::query()
                                    ->where('brand_id', $brandId)
                                    ->orderBy('nama_artikel')
                                    ->pluck('nama_artikel', 'id')
                                    ->all();
                            })
                            ->disabled(fn (Get $get): bool => blank($get('brand_id')))
                            ->placeholder('Pilih brand terlebih dahulu')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?SablonHarian $record) {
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

                                return ArtikelVariantCascade::opsiWarna((int) $artikelId);
                            })
                            ->disabled(fn (Get $get): bool => blank($get('artikel_id_filter')))
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?SablonHarian $record) {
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
                        DatePicker::make('tanggal')
                            ->default(now())
                            ->required(),
                        AngkaInput::make('jumlah_pcs')
                            ->live(onBlur: true)
                            ->required()
                            // Tidak boleh melebihi sisa Stok Hasil Cutting varian terpilih --
                            // beda dari filosofi "stok minus cuma warning" di PenyesuaianStok
                            // (itu koreksi manual data lama), di sini DIBLOK keras karena
                            // sablon secara fisik tidak mungkin memproses lebih banyak dari
                            // yang sudah dipotong. Koreksi kalau datanya memang keliru
                            // menyusul lewat fitur penyesuaian manual di Tahap 4.
                            ->rule(function (Get $get, ?SablonHarian $record): Closure {
                                return function (string $attribute, $value, Closure $fail) use ($get, $record): void {
                                    $variantId = $get('artikel_variant_id');
                                    $jumlah = Angka::parse($value);

                                    if (! $variantId || ! $jumlah) {
                                        return;
                                    }

                                    $sisaHasilCutting = ArtikelVariant::find($variantId)?->sisa_stok_hasil_cutting ?? 0;

                                    // Saat EDIT, jumlah_pcs record ini sendiri sudah ikut
                                    // terhitung di sisa_stok_hasil_cutting (karena mengurangi
                                    // via sablon_harians) -- tambahkan kembali nilai LAMA-nya
                                    // supaya batas atas yang dibandingkan adil (tidak
                                    // menghukum record ini atas pengurangan yang dibuatnya
                                    // sendiri). $record null saat Create, jadi +0.
                                    $batasAtas = $sisaHasilCutting + ($record->jumlah_pcs ?? 0);

                                    if ($jumlah > $batasAtas) {
                                        $fail("Jumlah tidak boleh melebihi sisa Stok Hasil Cutting varian ini ({$batasAtas} pcs).");
                                    }
                                };
                            }),
                        Placeholder::make('sisa_stok_hasil_cutting_info')
                            ->label('Sisa Stok Hasil Cutting')
                            ->content(function (Get $get): string {
                                $variant = ArtikelVariant::find($get('artikel_variant_id'));

                                return $variant ? Angka::format($variant->sisa_stok_hasil_cutting) . ' pcs' : '-';
                            }),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
