<?php

namespace App\Filament\Resources\InvoiceBrands\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use App\Models\InvoiceBrand;
use App\Models\InvoiceBrandDetail;
use App\Models\Pengiriman;
use App\Models\PengirimanDetail;
use App\Support\Angka;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class InvoiceBrandForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Tagihan')
                    ->columns(2)
                    ->schema([
                        Select::make('brand_id')
                            ->relationship('brand', 'nama_brand')
                            ->searchable()
                            ->preload()
                            ->live()
                            // Ganti brand -> daftar pengiriman yang relevan otomatis berubah,
                            // reset baris detail yang mungkin sudah dipilih dari brand LAMA
                            // supaya tidak ikut ke-submit menunjuk pengiriman brand yang salah.
                            ->afterStateUpdated(fn (Set $set) => $set('detail', []))
                            ->required(),
                        TextInput::make('nomor_tagihan')
                            ->label('Nomor Tagihan')
                            // Cuma dipakai untuk PREVIEW di create -- nomor final SEBENARNYA
                            // tetap di-generate ulang di InvoiceBrand::booted() (creating)
                            // supaya tidak race condition kalau ada 2 tagihan dibuat hampir
                            // bersamaan (default() di sini dievaluasi saat form dibuka, bisa
                            // beda dengan nomor final saat submit beneran terjadi).
                            ->default(fn (): string => InvoiceBrand::generateNomorTagihan())
                            ->required()
                            ->disabled()
                            ->dehydrated(),
                        DatePicker::make('tanggal_tagihan')
                            ->default(now())
                            ->required(),
                        Textarea::make('keterangan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),

                Section::make('Detail Artikel yang Ditagih')
                    ->schema([
                        // Jalan pintas: daripada isi baris Repeater satu-satu manual (Tanggal
                        // Pengiriman -> Artikel -> Qty berkali-kali), admin bisa centang
                        // langsung SEMUA baris pengiriman yang belum ditagih (utk brand yang
                        // sedang dipilih) lewat modal checklist ini, lalu Repeater di bawah
                        // otomatis terisi satu baris per item yang dicentang (qty default =
                        // sisa_belum_ditagih penuh, tetap bisa diedit manual sesudahnya kalau
                        // mau dicicil).
                        Actions::make([
                            Action::make('pilihDariPengirimanBelumDitagih')
                                ->label('Pilih dari Pengiriman Belum Ditagih')
                                ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                                ->color('gray')
                                ->disabled(fn (Get $get): bool => blank($get('brand_id')))
                                ->schema(function (Get $get): array {
                                    $brandId = $get('brand_id');

                                    $options = PengirimanDetail::query()
                                        ->whereHas('pengiriman', fn ($query) => $query->where('brand_id', $brandId))
                                        ->with(['artikelVariant.artikel', 'artikelVariant.warna', 'artikelVariant.ukuran', 'pengiriman'])
                                        ->get()
                                        // Sama seperti Select 'tanggal_pengiriman_id'/
                                        // 'pengiriman_detail_id' di Repeater bawah -- cuma baris
                                        // yang sisa_belum_ditagih-nya masih > 0 yang relevan.
                                        ->filter(fn (PengirimanDetail $pd): bool => $pd->sisa_belum_ditagih > 0)
                                        ->sortByDesc(fn (PengirimanDetail $pd) => $pd->pengiriman->tanggal_kirim)
                                        ->mapWithKeys(fn (PengirimanDetail $pd): array => [
                                            $pd->id => "{$pd->artikelVariant->nama_lengkap} (kirim "
                                                . Carbon::parse($pd->pengiriman->tanggal_kirim)->locale('id')->translatedFormat('d M Y')
                                                . ", sisa {$pd->sisa_belum_ditagih} pcs)",
                                        ]);

                                    return [
                                        CheckboxList::make('pengiriman_detail_ids')
                                            ->hiddenLabel()
                                            ->options($options)
                                            ->searchable()
                                            ->bulkToggleable()
                                            ->columns(1)
                                            ->required()
                                            ->helperText(
                                                $options->isEmpty()
                                                    ? 'Tidak ada pengiriman brand ini yang masih punya sisa belum ditagih.'
                                                    : 'Qty yang ditambahkan otomatis = sisa penuh yang belum ditagih, bisa diedit manual sesudahnya.'
                                            ),
                                    ];
                                })
                                // Kalau brand_id belum dipilih, Action ini sudah ->disabled()
                                // di atas (tombolnya sendiri tidak bisa diklik) -- notifikasi
                                // ini jaga-jaga tambahan kalau somehow tetap ke-trigger.
                                ->action(function (array $data, Get $get, Set $set) {
                                    if (blank($get('brand_id'))) {
                                        Notification::make()
                                            ->title('Pilih brand terlebih dahulu.')
                                            ->warning()
                                            ->send();

                                        return;
                                    }

                                    $terpilih = PengirimanDetail::query()
                                        ->whereIn('id', $data['pengiriman_detail_ids'] ?? [])
                                        ->get();

                                    $baris = [];

                                    foreach ($terpilih as $pengirimanDetail) {
                                        // Key WAJIB unique string (bukan index numerik biasa) --
                                        // sama seperti pola UUID yang dipakai Filament sendiri
                                        // saat item Repeater ditambah manual lewat tombol
                                        // "Tambah artikel", supaya tidak bentrok/tertimpa sesama
                                        // item.
                                        $baris[(string) Str::uuid()] = [
                                            'tanggal_pengiriman_id' => $pengirimanDetail->pengiriman_id,
                                            'pengiriman_detail_id' => $pengirimanDetail->id,
                                            'qty' => Angka::format($pengirimanDetail->sisa_belum_ditagih),
                                            'harga_satuan' => Angka::format($pengirimanDetail->harga_jual_saat_itu),
                                        ];
                                    }

                                    // MENGGANTI (bukan menambah ke) isi Repeater yang sudah ada
                                    // -- baris default kosong (dari defaultItems(1) saat form
                                    // dibuka) tidak perlu dipertahankan begitu checklist ini
                                    // dipakai, dan memanggil action ini dua kali seharusnya
                                    // idempoten (hasil akhir = persis yang dicentang saat itu),
                                    // bukan menumpuk duplikat tiap kali diklik ulang.
                                    $set('detail', $baris);

                                    Notification::make()
                                        ->title(count($baris) . ' item pengiriman ditambahkan ke tagihan.')
                                        ->success()
                                        ->send();
                                }),
                        ]),
                        Repeater::make('detail')
                            ->relationship('detail')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah artikel')
                            ->minItems(1)
                            ->defaultItems(1)
                            // ->live() supaya tambah/hapus card ikut me-refresh Placeholder
                            // "Total Item Diinput" di bawah.
                            ->live()
                            ->itemLabel(fn (?int $index): string => 'Item #' . (($index ?? 0) + 1))
                            ->columns(2)
                            ->columnSpanFull()
                            ->schema([
                                // Dua Select berjenjang: pilih Tanggal Pengiriman dulu
                                // (mempersempit pilihan), baru pilih Artikel dari pengiriman
                                // tanggal itu -- sebelumnya SATU dropdown "Pengiriman" berisi
                                // semua tanggal tercampur jadi satu daftar panjang & susah
                                // dicari. Sumbernya tetap WAJIB dari PengirimanDetail
                                // (pengiriman yang benar-benar sudah terjadi ke brand ini),
                                // bukan bebas pilih Artikel->Varian manual -- artikel_variant_id
                                // & harga_satuan tetap di-derive otomatis dari baris pengiriman
                                // yang dipilih (lihat InvoiceBrandDetail::booted()).
                                Select::make('tanggal_pengiriman_id')
                                    ->label('Tanggal Pengiriman')
                                    ->options(function (Get $get, ?InvoiceBrandDetail $record): array {
                                        // '../../brand_id' (BUKAN 'brand_id' polos) -- closure
                                        // ini dipanggil dari DALAM options() milik Select yang
                                        // ada DI DALAM Repeater 'detail', jadi $get di sini
                                        // sudah di-scope ke level ITEM repeater. Perlu naik 2
                                        // level (keluar item, keluar komponen Repeater) untuk
                                        // sampai ke 'brand_id' di form utama -- pola yang sama
                                        // persis (dan bug yang sama yang harus dihindari) seperti
                                        // di PembayaranForm::configure(), lihat dokblok lengkap
                                        // di sana.
                                        $brandId = $get('../../brand_id');

                                        if (! $brandId) {
                                            return [];
                                        }

                                        return Pengiriman::query()
                                            ->where('brand_id', $brandId)
                                            ->with('details')
                                            ->get()
                                            // Cuma tanggal pengiriman yang MASIH punya minimal
                                            // satu baris detail dengan sisa belum ditagih > 0 --
                                            // sisa_belum_ditagih murni accessor PHP (bukan kolom
                                            // DB), jadi filter-nya di collection, bukan query SQL.
                                            // Sama seperti Select 'pengiriman_detail_id' di bawah:
                                            // qty baris yang SEDANG di-edit ikut dikembalikan ke
                                            // sisa PengirimanDetail-nya sendiri (bukan cuma pada
                                            // Select artikel-nya), supaya tanggal pengiriman baris
                                            // itu sendiri tidak hilang dari daftar saat Edit.
                                            ->filter(fn (Pengiriman $p): bool => $p->details->contains(
                                                fn (PengirimanDetail $d): bool => $d->sisa_belum_ditagih
                                                    + ($record?->pengiriman_detail_id === $d->id ? $record->qty : 0) > 0,
                                            ))
                                            ->sortByDesc('tanggal_kirim')
                                            ->mapWithKeys(fn (Pengiriman $p): array => [
                                                $p->id => Carbon::parse($p->tanggal_kirim)->locale('id')->translatedFormat('d M Y')
                                                    . ($p->no_surat_jalan ? " ({$p->no_surat_jalan})" : ''),
                                            ])
                                            ->all();
                                    })
                                    ->disabled(fn (Get $get): bool => blank($get('../../brand_id')))
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    // Bukan kolom asli di invoice_brand_details -- murni bantu
                                    // mempersempit opsi Select 'pengiriman_detail_id' di bawah,
                                    // tidak pernah disimpan ke database.
                                    ->dehydrated(false)
                                    // Saat edit baris yang sudah ada, Select ini tidak otomatis
                                    // ter-isi dari kolom manapun (bukan kolom asli) -- diturunkan
                                    // manual dari pengiriman_detail_id yang tersimpan lewat
                                    // $record.
                                    ->afterStateHydrated(function (Select $component, ?InvoiceBrandDetail $record) {
                                        if ($record?->pengiriman_detail_id) {
                                            $component->state($record->pengirimanDetail->pengiriman_id);
                                        }
                                    })
                                    ->afterStateUpdated(fn (Set $set) => $set('pengiriman_detail_id', null)),
                                Select::make('pengiriman_detail_id')
                                    ->label('Artikel')
                                    ->options(function (Get $get, ?InvoiceBrandDetail $record): array {
                                        $pengirimanId = $get('tanggal_pengiriman_id');

                                        if (! $pengirimanId) {
                                            return [];
                                        }

                                        return PengirimanDetail::query()
                                            ->where('pengiriman_id', $pengirimanId)
                                            ->with(['artikelVariant.artikel', 'artikelVariant.warna', 'artikelVariant.ukuran'])
                                            ->get()
                                            ->map(function (PengirimanDetail $pd) use ($record): array {
                                                $sisa = $pd->sisa_belum_ditagih;

                                                // Saat EDIT baris yang sudah ada: qty baris ini
                                                // SENDIRI ikut mengurangi sisa_belum_ditagih milik
                                                // PengirimanDetail yang lagi dipilihnya sendiri,
                                                // jadi kalau tidak dikembalikan, opsi yang lagi
                                                // dipilih itu keliatan "sisa 0" dan hilang dari
                                                // daftar (dropdown cuma nampilin ID mentah, bukan
                                                // label) -- sama persis pola $abaikanId di
                                                // InvoiceBrandDetail::alasanTidakBisaDisimpan().
                                                if ($record?->pengiriman_detail_id === $pd->id) {
                                                    $sisa += $record->qty;
                                                }

                                                return ['detail' => $pd, 'sisa' => $sisa];
                                            })
                                            // Cuma baris pengiriman yang masih ada sisa qty
                                            // belum ditagih yang boleh dipilih -- satu baris
                                            // pengiriman boleh dicicil ditagih di beberapa
                                            // invoice berbeda, jadi baris yang sudah habis
                                            // ditagih (sisa 0) tidak relevan lagi di sini.
                                            ->filter(fn (array $row): bool => $row['sisa'] > 0)
                                            // Tanggal TIDAK diulang lagi di label -- sudah
                                            // dipilih di step 'Tanggal Pengiriman' sebelumnya.
                                            ->mapWithKeys(fn (array $row): array => [
                                                $row['detail']->id => "{$row['detail']->artikelVariant->nama_lengkap} (sisa {$row['sisa']} pcs)",
                                            ])
                                            ->all();
                                    })
                                    ->disabled(fn (Get $get): bool => blank($get('tanggal_pengiriman_id')))
                                    ->placeholder('Pilih tanggal pengiriman terlebih dahulu')
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->required()
                                    ->afterStateUpdated(function (Get $get, Set $set) {
                                        $pengirimanDetail = PengirimanDetail::find($get('pengiriman_detail_id'));

                                        // harga_satuan di sini murni PREVIEW visual untuk user
                                        // (field-nya disabled + dehydrated(false) di bawah) --
                                        // nilai yang BENERAN tersimpan selalu di-derive ulang
                                        // secara otoritatif di InvoiceBrandDetail::booted(),
                                        // persis dari PengirimanDetail yang sama, jadi preview
                                        // ini tidak pernah bisa "menipu" hasil akhir yang
                                        // tersimpan.
                                        $set('harga_satuan', Angka::format($pengirimanDetail?->harga_jual_saat_itu ?? 0));

                                        // Auto-fill qty dengan SISA belum ditagih sebagai
                                        // default -- murni kemudahan awal, user tetap bisa edit
                                        // manual sesudahnya (validasi max tetap berlaku lewat
                                        // ->rule() di bawah, tidak terpengaruh oleh ini).
                                        $set('qty', Angka::format($pengirimanDetail?->sisa_belum_ditagih));
                                    }),
                                AngkaInput::make('qty')
                                    ->minValue(1)
                                    ->required()
                                    ->live(onBlur: true)
                                    // Jaga integritas: qty tidak boleh diturunkan sampai di
                                    // bawah qty yang SUDAH dibayar (kalau baris ini sudah
                                    // punya riwayat pembayaran) -- mencegah sisa_qty jadi
                                    // "negatif" secara konsep (ditampilkan 0 lewat max(),
                                    // tapi datanya sendiri jadi tidak konsisten).
                                    ->rule(function (?InvoiceBrandDetail $record) {
                                        return function (string $attribute, $value, \Closure $fail) use ($record) {
                                            if (! $record) {
                                                return;
                                            }

                                            $qtyDibayar = $record->qty_dibayar;

                                            if ($qtyDibayar > 0 && (int) Angka::parse($value) < $qtyDibayar) {
                                                $fail("Qty tidak boleh kurang dari {$qtyDibayar} pcs (sudah ada pembayaran untuk baris ini).");
                                            }
                                        };
                                    })
                                    // Batas atas terhadap sisa qty pengiriman yang belum
                                    // ditagih -- pola sama persis dengan validasi overpayment
                                    // qty_dibayar di PembayaranDetailRepeater (rule closure
                                    // yang query ulang sumber kebenarannya via
                                    // InvoiceBrandDetail::alasanTidakBisaDisimpan(), bukan
                                    // cuma andalkan aturan client-side). $record?->id dikirim
                                    // sebagai $abaikanId supaya qty LAMA baris ini sendiri
                                    // (saat Edit) tidak ikut dihitung sebagai "sudah ditagih".
                                    ->rule(function (Get $get, ?InvoiceBrandDetail $record) {
                                        return function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                                            $pengirimanDetail = PengirimanDetail::find($get('pengiriman_detail_id'));

                                            if (! $pengirimanDetail) {
                                                return;
                                            }

                                            $alasan = InvoiceBrandDetail::alasanTidakBisaDisimpan(
                                                $pengirimanDetail,
                                                (int) Angka::parse($value),
                                                $record?->id,
                                            );

                                            if ($alasan !== null) {
                                                $fail($alasan);
                                            }
                                        };
                                    })
                                    // Live preview batas qty SEBELUM submit, bukan cuma
                                    // setelah kena error validasi -- pola sama persis dengan
                                    // helperText() qty_dibayar di PembayaranDetailRepeater.
                                    ->helperText(function (Get $get, ?InvoiceBrandDetail $record): ?string {
                                        $pengirimanDetail = PengirimanDetail::find($get('pengiriman_detail_id'));

                                        if (! $pengirimanDetail) {
                                            return null;
                                        }

                                        // Sama seperti options() Select 'pengiriman_detail_id' di
                                        // atas -- qty baris yang SEDANG di-edit dikembalikan dulu
                                        // ke sisa_belum_ditagih, supaya angka yang ditampilkan
                                        // konsisten dengan batas atas yang SEBENARNYA berlaku
                                        // (sesuai $abaikanId di ->rule() di bawah), bukan angka
                                        // mentah yang sudah "termakan" oleh baris ini sendiri.
                                        $sisa = $pengirimanDetail->sisa_belum_ditagih;

                                        if ($record?->pengiriman_detail_id === $pengirimanDetail->id) {
                                            $sisa += $record->qty;
                                        }

                                        return "Sisa belum ditagih: {$sisa} pcs.";
                                    }),
                                AngkaInput::rupiah('harga_satuan')
                                    ->label('Harga Satuan (dari pengiriman)')
                                    // Bukan lagi diinput manual -- nilai final SELALU
                                    // di-derive otoritatif dari
                                    // PengirimanDetail::harga_jual_saat_itu di
                                    // InvoiceBrandDetail::booted() (harga historis SAAT
                                    // pengiriman terjadi, bukan harga master Artikel yang
                                    // bisa berubah belakangan). Disabled + dehydrated(false)
                                    // supaya jelas ini murni tampilan info, bukan field yang
                                    // dikirim/dipercaya dari client.
                                    ->disabled()
                                    ->dehydrated(false),
                                Placeholder::make('subtotal_preview')
                                    ->label('Subtotal')
                                    ->content(function (Get $get): string {
                                        $qty = (float) (Angka::parse($get('qty')) ?? 0);
                                        $harga = (float) (Angka::parse($get('harga_satuan')) ?? 0);

                                        return 'Rp ' . number_format($qty * $harga, 0, ',', '.');
                                    })
                                    ->columnSpanFull(),
                            ]),

                        Placeholder::make('jumlah_item_info')
                            ->label('Total Item Diinput')
                            ->content(fn (Get $get): string => count($get('detail') ?? []) . ' item')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
