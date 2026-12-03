<?php

namespace App\Filament\Resources\ProduksiHarians\Schemas;

use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\Pegawai;
use App\Models\Pesanan;
use App\Models\ProduksiHarian;
use App\Models\TargetProduksi;
use App\Filament\Forms\Components\AngkaInput;
use App\Support\Angka;
use App\Support\ArtikelVariantCascade;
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

class ProduksiHarianForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Produksi Harian')
                    ->columns(2)
                    ->schema([
                        Select::make('pegawai_id')
                            ->relationship(
                                name: 'pegawai',
                                titleAttribute: 'nama',
                                modifyQueryUsing: fn (Builder $query) => $query->where('status', 'aktif'),
                            )
                            // Label opsi "kode - nama" (mis. "37 - Hendi") kalau
                            // kode_pegawai sudah diisi, cuma nama kalau belum -- supaya
                            // pegawai lama (belum punya kode) tetap tampil normal.
                            // searchable(['kode_pegawai','nama']) supaya admin bisa ketik
                            // kode ("37") langsung ketemu, tidak wajib hafal ejaan nama
                            // persis -- solusi kasus nama mirip/pendek (hendi/nandi/nendi).
                            ->getOptionLabelFromRecordUsing(fn (Pegawai $record): string => filled($record->kode_pegawai)
                                ? "{$record->kode_pegawai} - {$record->nama}"
                                : $record->nama)
                            ->searchable(['kode_pegawai', 'nama'])
                            ->preload()
                            ->required(),
                        // Filter Brand di atas Artikel -- SENGAJA virtual juga (dehydrated
                        // false, tidak ada kolom brand_id di produksi_harians dan memang
                        // tidak perlu ada -- keputusan eksplisit, cukup mempersempit dropdown
                        // Artikel di bawah, bukan kebutuhan laporan/filter List). Pola persis
                        // sama dengan artikel_id_filter di bawah: virtual, di-hydrate manual
                        // saat edit, reset field turunannya saat berubah.
                        Select::make('brand_id')
                            ->label('Brand')
                            ->options(fn (): array => Brand::query()->orderBy('nama_brand')->pluck('nama_brand', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->dehydrated(false)
                            // Saat edit record lama (dibuat sebelum field Brand ini ada),
                            // turunkan brand_id dari artikel_variant yang sudah tersimpan --
                            // supaya dropdown Artikel di bawah tidak kosong/disabled saat
                            // buka form edit data lama.
                            ->afterStateHydrated(function (Select $component, ?ProduksiHarian $record) {
                                if ($record?->artikel_variant_id) {
                                    $component->state($record->artikelVariant->artikel->brand_id);
                                }
                            })
                            ->afterStateUpdated(function (Set $set) {
                                $set('artikel_id_filter', null);
                                $set('warna_filter_id', null);
                                $set('artikel_variant_id', null);
                            }),
                        // Tiga Select berjenjang: Artikel -> Warna -> Ukuran. Dulu cuma 2
                        // langkah (Artikel -> Varian gabungan warna+ukuran dalam satu
                        // dropdown), tapi kalau satu artikel punya banyak kombinasi
                        // warna x ukuran, dropdown Varian jadi panjang dan susah dicari --
                        // dipecah supaya tiap dropdown cuma berisi pilihan yang benar-benar
                        // relevan pada tahap itu. Lihat catatan lengkap soal kenapa pola
                        // berjenjang ini dipakai (bukan satu Select relationship() dengan
                        // searchable(['warna','ukuran'])) di
                        // ArtikelVariant::getNamaLengkapAttribute().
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
                            // Bukan kolom asli di produksi_harians -- murni bantu mempersempit
                            // opsi Select warna & varian di bawah, tidak pernah disimpan ke
                            // database.
                            ->dehydrated(false)
                            // Saat edit record yang sudah ada, Select ini tidak otomatis
                            // ter-isi dari kolom manapun (bukan kolom asli) -- diturunkan
                            // manual dari artikel_variant_id yang tersimpan lewat $record.
                            ->afterStateHydrated(function (Select $component, ?ProduksiHarian $record) {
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
                                // App\Support\ArtikelVariantCascade, dipakai bareng di 4
                                // form yang punya cascade Artikel->Warna->Ukuran yang sama.
                                return ArtikelVariantCascade::opsiWarna((int) $artikelId);
                            })
                            ->disabled(fn (Get $get): bool => blank($get('artikel_id_filter')))
                            ->searchable()
                            ->preload()
                            ->live()
                            // Sama seperti artikel_id_filter -- bukan kolom asli, murni
                            // mempersempit opsi Ukuran di bawah.
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?ProduksiHarian $record) {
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

                                // Cuma nama ukuran saja sebagai label -- artikel & warna
                                // sudah dipilih di 2 langkah sebelumnya, tidak perlu diulang
                                // di sini.
                                return ArtikelVariantCascade::queryVarian((int) $artikelId, $warnaId)
                                    ->with('ukuran')
                                    ->get()
                                    // Urut LOGIS (S, M, L, XL) lewat Ukuran::urutan, bukan
                                    // alfabetis/urutan insert -- lihat Ukuran::scopeUrut(),
                                    // di sini diterapkan ke collection PHP (bukan query DB)
                                    // karena hasilnya sudah di-load lewat get() di atas.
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
                            ->required(),
                        Placeholder::make('preview_subtotal')
                            ->label('Preview Subtotal')
                            ->content(function (Get $get): string {
                                $jumlahPcs = (float) (Angka::parse($get('jumlah_pcs')) ?? 0);
                                $upahPerPcs = (float) (ArtikelVariant::find($get('artikel_variant_id'))?->artikel?->upah_jahit_per_pcs ?? 0);

                                return 'Rp ' . number_format($jumlahPcs * $upahPerPcs, 0, ',', '.');
                            }),
                    ]),

                // Keduanya opsional -- produksi harian tetap sah tanpa ditandai ke rencana
                // apapun. target_produksi_id & pesanan_id independen satu sama lain (lihat
                // catatan yang sama di migration alter_produksi_harians_add_target_produksi_id).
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
}
