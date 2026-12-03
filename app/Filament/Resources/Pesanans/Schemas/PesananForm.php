<?php

namespace App\Filament\Resources\Pesanans\Schemas;

use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Bahan;
use App\Models\PesananDetail;
use App\Support\Angka;
use App\Support\ArtikelVariantCascade;
use App\Filament\Forms\Components\AngkaInput;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Pesanan merekam PO/permintaan resmi dari brand -- nomor_po_brand & dokumen_po sengaja
 * TERPISAH dari nomor_tagihan/no_surat_jalan (InvoiceBrand/Pengiriman) yang auto-generate:
 * nomor PO di sini MILIK BRAND (format bebas beda-beda tiap brand), diinput manual apa
 * adanya, bukan nomor internal Derras.
 */
class PesananForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pesanan')
                    ->columns(2)
                    ->schema([
                        Select::make('brand_id')
                            ->relationship('brand', 'nama_brand')
                            ->searchable()
                            ->preload()
                            ->live()
                            // Ganti brand -> daftar Artikel yang relevan otomatis berubah,
                            // reset baris detail yang mungkin sudah dipilih dari brand LAMA
                            // -- pola sama persis dengan PengirimanForm/InvoiceBrandForm.
                            ->afterStateUpdated(fn (Set $set) => $set('details', []))
                            ->required(),
                        DatePicker::make('tanggal_pesan')
                            ->default(now())
                            ->required(),
                        TextInput::make('nomor_po_brand')
                            ->label('Nomor PO Brand')
                            ->nullable()
                            ->helperText('Nomor referensi PO versi brand sendiri (kalau ada) -- format bebas, bukan nomor internal.'),
                        FileUpload::make('dokumen_po')
                            ->label('Dokumen PO')
                            ->directory('dokumen-po')
                            ->nullable()
                            ->helperText('Lampiran PO asli dari brand (PDF/foto/Excel), kalau ada.'),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),

                // Modul Cutting & Sablon -- metadata OPSIONAL, dipakai CuttingHarianResource
                // buat tahu "PO ini untuk artikel+warna apa, dan berapa roll rencananya"
                // (lihat dokblok lengkap di migration alter_pesanans_add_artikel_warna_jumlah_roll).
                // SENGAJA terpisah dari Repeater 'details' di bawah (yang tetap mendukung PO
                // generik multi-artikel/warna seperti sebelumnya) -- bukan pengganti, cuma
                // tambahan buat PO yang memang akan masuk alur Cutting.
                Section::make('Info untuk Cutting & Sablon (opsional)')
                    ->description('Isi kalau PO ini akan diproses lewat modul Cutting Harian. Boleh dikosongkan untuk PO yang tidak lewat alur itu.')
                    ->columns(3)
                    ->schema([
                        Select::make('artikel_id')
                            ->label('Artikel')
                            ->relationship('artikel', 'nama_artikel')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('warna_id', null))
                            ->nullable(),
                        Select::make('warna_id')
                            ->label('Warna')
                            ->options(function (Get $get): array {
                                $artikelId = $get('artikel_id');

                                if (! $artikelId) {
                                    return [];
                                }

                                return ArtikelVariantCascade::opsiWarna((int) $artikelId);
                            })
                            ->disabled(fn (Get $get): bool => blank($get('artikel_id')))
                            ->searchable()
                            ->nullable()
                            ->helperText('Untuk warna kombinasi (mis. "Hitam-Abu"), pilih/buat 1 entri Warna tersendiri yang mewakili kombinasi itu.'),
                        AngkaInput::make('jumlah_roll')
                            ->label('Jumlah Roll (total PO ini)')
                            ->live()
                            ->helperText('Perkiraan total roll kebutuhan -- dipakai habis sekaligus saat PO ini dipotong (1 PO = 1 kali kerja cutting).'),
                    ]),

                Section::make('Bahan untuk Cutting (opsional)')
                    ->description('Daftar bahan (roll kain) yang dipakai PO ini -- bisa lebih dari 1 baris untuk warna kombinasi.')
                    ->schema([
                        Repeater::make('pesananBahans')
                            ->relationship('pesananBahans')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah bahan')
                            ->defaultItems(0)
                            ->live()
                            ->columns(2)
                            ->columnSpanFull()
                            ->schema([
                                Select::make('bahan_id')
                                    ->label('Bahan')
                                    ->options(fn (): array => Bahan::query()->orderBy('nama_bahan')->pluck('nama_bahan', 'id')->all())
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->distinct(),
                                AngkaInput::make('jumlah_roll')
                                    ->label('Jumlah Roll')
                                    ->required()
                                    ->live()
                                    // Total SEMUA baris bahan tidak boleh melebihi "Jumlah Roll
                                    // (total PO ini)" di header -- divalidasi di sini (closure
                                    // custom, BUKAN ->minValue()/->maxValue(), lihat dokblok
                                    // AngkaInput kenapa: nilainya string ber-format titik ribuan
                                    // saat divalidasi, harus di-Angka::parse() dulu baru
                                    // dibandingkan numerik).
                                    ->rule(function (Get $get): Closure {
                                        return function (string $attribute, $value, Closure $fail) use ($get): void {
                                            $jumlahRollPo = Angka::parse($get('../../jumlah_roll'));

                                            if (! $jumlahRollPo || $jumlahRollPo <= 0) {
                                                return;
                                            }

                                            $semuaBaris = $get('../../pesananBahans') ?? [];
                                            $totalSemuaBahan = collect($semuaBaris)
                                                ->sum(fn (array $baris) => (float) (Angka::parse($baris['jumlah_roll'] ?? null) ?? 0));

                                            if ($totalSemuaBahan > $jumlahRollPo) {
                                                $fail(
                                                    'Total jumlah roll semua bahan (' . Angka::format($totalSemuaBahan)
                                                    . ') tidak boleh melebihi "Jumlah Roll (total PO ini)" (' . Angka::format($jumlahRollPo) . ').'
                                                );
                                            }
                                        };
                                    }),
                            ]),
                    ]),

                Section::make('Item Pesanan')
                    ->schema([
                        Repeater::make('details')
                            ->relationship('details')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah artikel')
                            ->minItems(1)
                            ->defaultItems(1)
                            ->columns(2)
                            ->columnSpanFull()
                            ->schema([
                                // Tiga Select berjenjang: Artikel -> Warna -> Ukuran -- lihat
                                // catatan lengkap pola ini di ProduksiHarianForm. Termasuk
                                // dukungan "Tanpa Warna" (App\Support\ArtikelVariantCascade)
                                // untuk artikel polos.
                                Select::make('artikel_id_filter')
                                    ->label('Artikel')
                                    ->options(function (Get $get): array {
                                        // '../../brand_id' -- closure ini di DALAM item
                                        // Repeater, naik 2 level ke form utama. Lihat dokblok
                                        // lengkap soal ini di PembayaranDetailRepeater.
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
                                    ->afterStateHydrated(function (Select $component, ?PesananDetail $record) {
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
                                    ->afterStateHydrated(function (Select $component, ?PesananDetail $record) {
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
                                AngkaInput::make('jumlah_dipesan')
                                    ->label('Jumlah Dipesan')
                                    ->minValue(1)
                                    ->required(),
                            ]),
                    ]),
            ]);
    }
}
