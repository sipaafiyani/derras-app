<?php

namespace App\Filament\Resources\Pengirimen\Schemas;

use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Pengiriman;
use App\Models\PengirimanDetail;
use App\Filament\Forms\Components\AngkaInput;
use App\Support\Angka;
use App\Support\ArtikelVariantCascade;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class PengirimanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pengiriman')
                    ->columns(2)
                    ->schema([
                        Select::make('brand_id')
                            ->relationship('brand', 'nama_brand')
                            ->searchable()
                            ->preload()
                            ->live()
                            // Ganti brand -> daftar Artikel yang relevan otomatis berubah,
                            // reset baris detail yang mungkin sudah dipilih dari brand LAMA
                            // supaya tidak ikut ke-submit menunjuk artikel milik brand yang
                            // salah -- pola sama persis dengan InvoiceBrandForm/PembayaranForm.
                            ->afterStateUpdated(fn (Set $set) => $set('details', []))
                            ->required(),
                        DatePicker::make('tanggal_kirim')
                            ->default(now())
                            ->required()
                            // Ganti tanggal -> preview No Surat Jalan ikut berubah (nomor
                            // urut harian per tanggal). Hanya di create -- di edit, nomor
                            // yang sudah tersimpan tidak boleh berubah.
                            ->live()
                            ->afterStateUpdated(function (Set $set, $state, string $operation): void {
                                if ($operation === 'create') {
                                    $set('no_surat_jalan', Pengiriman::previewNoSuratJalan(
                                        $state instanceof \DateTimeInterface ? $state->format('Y-m-d') : $state,
                                    ));
                                }
                            }),
                        TextInput::make('no_surat_jalan')
                            ->label('No Surat Jalan')
                            // Nomor otomatis -- tidak diinput manual. Di create tampilkan
                            // preview nomor yang AKAN dibuat (difinalkan di
                            // Pengiriman::booted() saat disimpan, guard race condition); di
                            // edit tampilkan nomor yang sudah tersimpan apa adanya.
                            ->disabled()
                            ->dehydrated(false)
                            ->formatStateUsing(fn ($state, string $operation, Get $get): ?string => $operation === 'create'
                                ? Pengiriman::previewNoSuratJalan($get('tanggal_kirim'))
                                : $state)
                            ->helperText(fn (string $operation): ?string => $operation === 'create'
                                ? 'Nomor otomatis, difinalkan saat pengiriman disimpan.'
                                : null),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),

                Section::make('Detail Artikel')
                    ->schema([
                        Repeater::make('details')
                            ->relationship('details')
                            ->label('Detail Artikel')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah artikel')
                            ->minItems(1)
                            ->reorderable()
                            ->defaultItems(1)
                            // ->live() supaya tambah/hapus card ikut me-refresh komponen lain
                            // di form (Placeholder "Total Item Diinput" & "Total Nilai" di
                            // bawah) -- tanpa ini, hitungannya baru sinkron saat ada
                            // interaksi field lain.
                            ->live()
                            // Penanda nomor urut di header tiap card ("Artikel #1", "#2", ...) --
                            // $index 0-based dari Filament.
                            ->itemLabel(fn (?int $index): string => 'Artikel #' . (($index ?? 0) + 1))
                            // Daftar kartu dibatasi tingginya (~3 artikel) lalu bisa
                            // di-scroll sendiri -- CSS-nya di AdminPanelProvider (render hook
                            // STYLES_AFTER, class 'fi-repeater-scroll').
                            ->extraAttributes(['class' => 'fi-repeater-scroll'])
                            ->columns(2)
                            ->columnSpanFull()
                            ->schema([
                                // Tiga Select berjenjang: Artikel -> Warna -> Ukuran -- lihat
                                // catatan lengkap pola ini di ProduksiHarianForm. Field-field
                                // di sini (artikel_id_filter, warna_filter_id,
                                // artikel_variant_id) semuanya SESAMA SIBLING di level ITEM
                                // Repeater yang sama, jadi $get()/$set() di antara mereka
                                // TIDAK butuh prefix '../' apa pun -- cukup naik level via
                                // '../../' untuk field 'brand_id' yang ada di LUAR Repeater
                                // (lihat closure options() artikel_id_filter di bawah).
                                Select::make('artikel_id_filter')
                                    ->label('Artikel')
                                    ->options(function (Get $get): array {
                                        // '../../brand_id' (BUKAN 'brand_id' polos) -- closure
                                        // ini dipanggil dari DALAM options() milik Select yang
                                        // ada DI DALAM Repeater 'details', jadi $get di sini
                                        // sudah di-scope ke level ITEM repeater. Perlu naik 2
                                        // level (keluar item, keluar komponen Repeater) untuk
                                        // sampai ke 'brand_id' di form utama -- pola yang sama
                                        // persis seperti di InvoiceBrandForm/PembayaranForm
                                        // (lihat dokblok lengkap soal bug ini di
                                        // PembayaranDetailRepeater).
                                        //
                                        // WAJIB difilter per brand -- Artikel adalah milik SATU
                                        // brand tertentu (artikels.brand_id), dan nama artikel
                                        // bisa sama persis antar brand berbeda (mis. dua brand
                                        // sama-sama punya artikel "Blasted"). Tanpa filter ini,
                                        // gampang salah pilih artikel milik brand LAIN saat
                                        // bikin Pengiriman untuk brand tertentu.
                                        $brandId = $get('../../brand_id');

                                        if (! $brandId) {
                                            return [];
                                        }

                                        return Artikel::query()
                                            ->where('brand_id', $brandId)
                                            ->orderBy('nama_artikel')
                                            ->pluck('nama_artikel', 'id')
                                            ->all();
                                    })
                                    ->disabled(fn (Get $get): bool => blank($get('../../brand_id')))
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->dehydrated(false)
                                    ->afterStateHydrated(function (Select $component, ?PengirimanDetail $record) {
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

                                        // Termasuk opsi semu "Tanpa Warna" kalau artikel ini
                                        // punya varian dengan warna_id null (artikel "polos")
                                        // -- lihat App\Support\ArtikelVariantCascade.
                                        return ArtikelVariantCascade::opsiWarna((int) $artikelId);
                                    })
                                    ->disabled(fn (Get $get): bool => blank($get('artikel_id_filter')))
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->dehydrated(false)
                                    ->afterStateHydrated(function (Select $component, ?PengirimanDetail $record) {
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

                                        // Varian (artikel+warna+ukuran) yang SUDAH dipilih di
                                        // baris LAIN repeater ini -- disembunyikan dari opsi
                                        // supaya tidak bisa dipilih dobel. Nilai baris INI
                                        // sendiri tetap dipertahankan ($current) biar tidak
                                        // ilang dari dropdown-nya sendiri. '../../details' =
                                        // seluruh array item repeater (naik dari item -> luar
                                        // komponen Repeater), pola yang sama dengan
                                        // '../../brand_id' di atas.
                                        $current = $get('artikel_variant_id');
                                        $dipakaiBarisLain = collect($get('../../details') ?? [])
                                            ->pluck('artikel_variant_id')
                                            ->filter()
                                            ->reject(fn ($id): bool => (string) $id === (string) $current)
                                            ->map(fn ($id): int => (int) $id)
                                            ->all();

                                        // Sisa stok ikut ditampilkan di label -- beda dari
                                        // ProduksiHarianForm/TargetProduksiForm, di sini sisa
                                        // stok SANGAT relevan untuk keputusan (pengiriman
                                        // MENGURANGI stok, dan tiap ukuran bisa punya sisa
                                        // yang beda-beda), jadi user bisa langsung lihat
                                        // ukuran mana yang stoknya cukup tanpa harus pilih
                                        // dulu baru cek Placeholder "Sisa Stok" di bawah.
                                        return ArtikelVariantCascade::queryVarian((int) $artikelId, $warnaId)
                                            ->whereNotIn('id', $dipakaiBarisLain)
                                            ->with('ukuran')
                                            ->get()
                                            // Urut LOGIS (S, M, L, XL) lewat Ukuran::urutan --
                                            // lihat catatan yang sama di ProduksiHarianForm.
                                            ->sortBy(fn (ArtikelVariant $variant): string => sprintf('%05d-%s', $variant->ukuran->urutan ?? PHP_INT_MAX, $variant->ukuran->nama_ukuran))
                                            ->mapWithKeys(fn (ArtikelVariant $variant): array => [
                                                $variant->id => "{$variant->ukuran->nama_ukuran} (sisa: {$variant->sisa_stok} pcs)",
                                            ])
                                            ->all();
                                    })
                                    ->disabled(fn (Get $get): bool => blank($get('warna_filter_id')))
                                    ->searchable()
                                    ->live()
                                    ->required()
                                    // Kombinasi artikel + warna + ukuran (= artikel_variant_id)
                                    // tidak boleh dobel di satu pengiriman -- kasih error jelas
                                    // di form sebelum submit, bukan menumpuk 2 baris untuk
                                    // varian yang sama.
                                    ->distinct()
                                    ->validationMessages([
                                        'distinct' => 'Artikel dengan warna & ukuran ini sudah ada di daftar. Ubah qty di baris yang sudah ada, bukan menambah baris baru.',
                                    ]),
                                Placeholder::make('sisa_stok_info')
                                    ->label('Sisa Stok')
                                    ->content(function (Get $get): string {
                                        $variant = ArtikelVariant::find($get('artikel_variant_id'));

                                        return $variant ? "{$variant->sisa_stok} pcs" : '-';
                                    }),
                                AngkaInput::make('jumlah_dikirim')
                                    ->required()
                                    ->live(onBlur: true)
                                    // SENGAJA soft warning, BUKAN validasi ->rule() yang
                                    // memblokir submit -- kirim melebihi sisa stok tetap
                                    // diperbolehkan (jadi kasus nyata: barang dikirim duluan,
                                    // produksinya menyusul/telat dicatat), admin cukup
                                    // diperingatkan lewat hint merah di sini, bukan dicegah.
                                    // sisa_stok sendiri murni hasil hitung (SUM masuk - SUM
                                    // keluar) -- kalau kirim melebihi stok saat ini, angkanya
                                    // otomatis jadi negatif di perhitungan berikutnya, itu
                                    // memang perilaku yang diinginkan (bukan bug yang perlu
                                    // dicegah di sini).
                                    ->hint(function (Get $get): ?string {
                                        $variant = ArtikelVariant::find($get('artikel_variant_id'));
                                        $jumlah = (int) (Angka::parse($get('jumlah_dikirim')) ?? 0);

                                        if (! $variant || $jumlah <= $variant->sisa_stok) {
                                            return null;
                                        }

                                        return "Stok {$variant->nama_lengkap} tidak mencukupi, sisa stok: {$variant->sisa_stok} pcs";
                                    })
                                    ->hintColor('danger'),
                                Placeholder::make('preview_subtotal_detail')
                                    ->label('Preview Subtotal')
                                    ->content(function (Get $get): string {
                                        $variant = ArtikelVariant::find($get('artikel_variant_id'));
                                        $jumlahDikirim = (float) (Angka::parse($get('jumlah_dikirim')) ?? 0);
                                        $hargaJualPerPcs = (float) ($variant?->artikel?->harga_jual_per_pcs ?? 0);

                                        return 'Rp ' . number_format($jumlahDikirim * $hargaJualPerPcs, 0, ',', '.');
                                    }),
                            ]),

                        Placeholder::make('preview_jumlah_item')
                            ->label('Total Item Diinput')
                            ->content(fn (Get $get): string => count($get('details') ?? []) . ' artikel')
                            ->columnSpanFull(),

                        Placeholder::make('preview_total_qty')
                            ->label('Total Qty Dikirim')
                            ->content(function (Get $get): string {
                                $totalQty = collect($get('details') ?? [])
                                    ->sum(fn (array $row): float => (float) (Angka::parse($row['jumlah_dikirim'] ?? null) ?? 0));

                                return Angka::format($totalQty) . ' pcs';
                            })
                            ->columnSpanFull(),

                        Placeholder::make('preview_total')
                            ->label('Total Nilai Kiriman (Preview)')
                            ->content(function (Get $get): string {
                                $rows = $get('details') ?? [];
                                $total = 0;

                                foreach ($rows as $row) {
                                    $variantId = $row['artikel_variant_id'] ?? null;

                                    if (! $variantId) {
                                        continue;
                                    }

                                    $jumlahDikirim = (float) (Angka::parse($row['jumlah_dikirim'] ?? null) ?? 0);
                                    $hargaJualPerPcs = (float) (ArtikelVariant::find($variantId)?->artikel?->harga_jual_per_pcs ?? 0);

                                    $total += $jumlahDikirim * $hargaJualPerPcs;
                                }

                                return 'Rp ' . number_format($total, 0, ',', '.');
                            })
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
