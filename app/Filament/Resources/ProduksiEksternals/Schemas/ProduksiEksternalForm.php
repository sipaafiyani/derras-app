<?php

namespace App\Filament\Resources\ProduksiEksternals\Schemas;

use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Pesanan;
use App\Models\ProduksiEksternal;
use App\Models\SubkontraktorArtikelHarga;
use App\Models\TargetProduksi;
use App\Filament\Forms\Components\AngkaInput;
use App\Support\Angka;
use App\Support\ArtikelVariantCascade;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ProduksiEksternalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Produksi Eksternal')
                    ->columns(2)
                    ->schema([
                        Select::make('subkontraktor_id')
                            ->label('Vendor')
                            ->relationship('subkontraktor', 'nama_konveksi')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required(),
                        // Tiga Select berjenjang: Artikel -> Warna -> Ukuran -- lihat catatan
                        // lengkap pola ini di ProduksiHarianForm.
                        Select::make('artikel_id_filter')
                            ->label('Artikel')
                            ->options(fn (): array => Artikel::query()->orderBy('nama_artikel')->pluck('nama_artikel', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?ProduksiEksternal $record) {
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
                            ->afterStateHydrated(function (Select $component, ?ProduksiEksternal $record) {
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
                            ->required()
                            // Validasi ini WAJIB ada di sini (bukan cuma Placeholder peringatan
                            // di bawah) -- sebelumnya kalau user submit tetap saat harga belum
                            // terdaftar, RuntimeException dari ProduksiEksternal::creating()
                            // lolos sampai lapisan model dan bikin request Livewire gagal
                            // dengan HTTP 500 mentah tanpa pesan apapun ke user (halaman diam
                            // saja, kelihatan seperti berhasil padahal datanya tidak tersimpan).
                            ->rule(function (Get $get) {
                                return function (string $attribute, $value, Closure $fail) use ($get) {
                                    if (! static::cariHargaBeli($get)) {
                                        $fail('Harga beli untuk kombinasi vendor & artikel ini belum terdaftar. Tambahkan dulu di halaman Vendor sebelum menyimpan.');
                                    }
                                };
                            }),
                        DatePicker::make('tanggal')
                            ->default(now())
                            ->required(),
                        AngkaInput::make('jumlah_pcs')
                            ->live(onBlur: true)
                            ->required(),
                        Placeholder::make('preview_subtotal')
                            ->label('Preview Subtotal')
                            ->content(function (Get $get): string {
                                $harga = static::cariHargaBeli($get);

                                if (! $harga) {
                                    return 'Harga belum terdaftar — tambahkan dulu di halaman Vendor.';
                                }

                                $jumlahPcs = (float) (Angka::parse($get('jumlah_pcs')) ?? 0);

                                return 'Rp ' . number_format($jumlahPcs * (float) $harga->harga_beli_per_pcs, 0, ',', '.');
                            })
                            ->color(fn (Get $get): ?string => static::cariHargaBeli($get) ? null : 'danger'),
                    ]),

                // Keduanya opsional -- pola sama persis dengan Section serupa di
                // ProduksiHarianForm.
                Section::make('Tandai ke rencana produksi (opsional)')
                    ->columns(2)
                    ->schema([
                        Select::make('target_produksi_id')
                            ->label('Target Produksi')
                            ->relationship(
                                name: 'targetProduksi',
                                titleAttribute: 'id',
                                modifyQueryUsing: fn (Builder $query, Get $get) => $query
                                    ->where('status', 'aktif')
                                    ->when(
                                        $get('artikel_variant_id'),
                                        fn (Builder $q, $variantId) => $q->where('artikel_variant_id', $variantId),
                                    ),
                            )
                            ->getOptionLabelFromRecordUsing(
                                fn (TargetProduksi $record): string => "{$record->artikelVariant->nama_lengkap} — target {$record->jumlah_target} pcs",
                            )
                            ->searchable()
                            ->preload()
                            ->live()
                            ->nullable(),
                        Select::make('pesanan_id')
                            ->label('Pesanan')
                            ->relationship(
                                name: 'pesanan',
                                titleAttribute: 'id',
                                // "Non-selesai" merujuk kolom pesanans.status yang tersimpan
                                // (bukan Pesanan::getStatusOtomatis(), yang murni kalkulasi dan
                                // tidak otomatis sinkron dengan kolom status).
                                modifyQueryUsing: fn (Builder $query) => $query->where('status', '!=', 'selesai'),
                            )
                            ->getOptionLabelFromRecordUsing(
                                fn (Pesanan $record): string => $record->brand->nama_brand . ' — '
                                    . Carbon::parse($record->tanggal_pesan)->translatedFormat('d M Y'),
                            )
                            ->searchable()
                            ->preload()
                            ->nullable(),
                    ]),
            ]);
    }

    /**
     * Cari SubkontraktorArtikelHarga yang cocok subkontraktor_id+artikel_id yang lagi dipilih
     * di form, ambil yang berlaku_mulai paling baru -- persis logika yang dipakai model event
     * ProduksiEksternal::creating(), supaya preview di form selalu konsisten dengan harga yang
     * BENERAN akan dikunci saat disimpan. Harga beli tetap terdaftar per Artikel (bukan per
     * varian) -- artikel_id diambil lewat varian yang dipilih di form.
     */
    protected static function cariHargaBeli(Get $get): ?SubkontraktorArtikelHarga
    {
        $subkontraktorId = $get('subkontraktor_id');
        $artikelId = ArtikelVariant::find($get('artikel_variant_id'))?->artikel_id;

        if (! $subkontraktorId || ! $artikelId) {
            return null;
        }

        return SubkontraktorArtikelHarga::query()
            ->where('subkontraktor_id', $subkontraktorId)
            ->where('artikel_id', $artikelId)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->first();
    }
}
