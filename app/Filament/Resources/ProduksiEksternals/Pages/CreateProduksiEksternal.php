<?php

namespace App\Filament\Resources\ProduksiEksternals\Pages;

use App\Filament\Forms\Components\AngkaInput;
use App\Filament\Resources\ProduksiEksternals\ProduksiEksternalResource;
use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Pesanan;
use App\Models\ProduksiEksternal;
use App\Models\SubkontraktorArtikelHarga;
use App\Models\TargetProduksi;
use App\Support\Angka;
use App\Support\ArtikelVariantCascade;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CreateProduksiEksternal extends CreateRecord
{
    protected static string $resource = ProduksiEksternalResource::class;

    /**
     * Dipakai di getCreatedNotification() -- diisi di handleRecordCreation() karena record
     * yang tersimpan sudah lebih dari satu, sama seperti pola CreateProduksiHarian.
     */
    private int $jumlahRecordDibuat = 0;

    /**
     * Form khusus create ini SENGAJA beda dari ProduksiEksternalForm (yang dipakai Edit) --
     * pola yang sama persis dengan CreatePemakaianBahanHarian/CreateProduksiHarian: di
     * lapangan, satu kiriman dari vendor biasanya berisi beberapa artikel sekaligus untuk
     * tanggal yang sama, jadi header (subkontraktor_id + tanggal) ditaruh sekali, lalu
     * Repeater 'items' berisi baris artikel+warna+ukuran+jumlah_pcs per artikel.
     *
     * ProduksiEksternalForm.php (dipakai ProduksiEksternalResource::form(), jadi juga dipakai
     * EditProduksiEksternal) TIDAK disentuh sama sekali -- Edit tetap form single-row seperti
     * semula, tidak ada perubahan tambahan di situ.
     *
     * Repeater 'items' TIDAK di-relationship() -- produksi_eksternals itu sendiri tabel FLAT
     * row-per-kombinasi (BUKAN header-detail seperti pengirimans/pengiriman_details), jadi
     * tidak ada tabel detail untuk di-bind. State Repeater ini murni array sementara di form,
     * dipecah manual di handleRecordCreation() jadi banyak baris ProduksiEksternal sekaligus.
     *
     * Section "Tandai ke rencana produksi" SENGAJA di DALAM tiap item Repeater (bukan di luar
     * seperti CreateProduksiHarian) -- tiap artikel di sini bisa menuju target_produksi_id/
     * pesanan_id yang BERBEDA-beda, tidak seperti CreateProduksiHarian yang memakainya sebagai
     * satu penanda untuk seluruh submit.
     */
    public function form(Schema $schema): Schema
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
                        DatePicker::make('tanggal')
                            ->default(now())
                            ->required(),
                    ]),

                Section::make('Daftar Artikel yang Dikirim')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah artikel')
                            ->minItems(1)
                            ->defaultItems(1)
                            // ->live() supaya tambah/hapus/ubah card ikut me-refresh Placeholder
                            // "Total Keseluruhan" di bawah Repeater.
                            ->live()
                            ->itemLabel(fn (?int $index): string => 'Artikel #' . (($index ?? 0) + 1))
                            ->extraAttributes(['class' => 'fi-repeater-scroll'])
                            ->columns(2)
                            ->columnSpanFull()
                            ->schema([
                                // Tiga Select berjenjang: Artikel -> Warna -> Ukuran, SESAMA
                                // SIBLING di level ITEM Repeater yang sama -- $get()/$set() di
                                // antara mereka TIDAK butuh prefix '../' apa pun. subkontraktor_id
                                // (header, DI LUAR Repeater) butuh naik 2 level ('../../') --
                                // lihat cariHargaBeli()/preview di bawah.
                                Select::make('artikel_id_filter')
                                    ->label('Artikel')
                                    ->options(fn (): array => Artikel::query()->orderBy('nama_artikel')->pluck('nama_artikel', 'id')->all())
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->dehydrated(false)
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
                                    ->required()
                                    // Sama seperti ProduksiEksternalForm asli -- validasi harga
                                    // WAJIB di sini (bukan cuma Placeholder peringatan di bawah),
                                    // supaya submit dengan harga belum terdaftar ditolak SEBELUM
                                    // sempat menyentuh handleRecordCreation() sama sekali, bukan
                                    // baru ketahuan di tengah loop insert.
                                    ->rule(function (Get $get): Closure {
                                        return function (string $attribute, $value, Closure $fail) use ($get) {
                                            $subkontraktorId = $get('../../subkontraktor_id');
                                            $artikelId = ArtikelVariant::find($value)?->artikel_id;

                                            if (! static::cariHargaBeli($subkontraktorId, $artikelId)) {
                                                $fail('Harga beli untuk kombinasi vendor & artikel ini belum terdaftar. Tambahkan dulu di halaman Vendor sebelum menyimpan.');
                                            }
                                        };
                                    }),
                                AngkaInput::make('jumlah_pcs')
                                    ->live(onBlur: true)
                                    ->required(),
                                Placeholder::make('preview_subtotal_item')
                                    ->label('Preview Subtotal')
                                    ->content(function (Get $get): string {
                                        $subkontraktorId = $get('../../subkontraktor_id');
                                        $artikelId = ArtikelVariant::find($get('artikel_variant_id'))?->artikel_id;
                                        $harga = static::cariHargaBeli($subkontraktorId, $artikelId);

                                        if (! $harga) {
                                            return 'Harga belum terdaftar — tambahkan dulu di halaman Vendor.';
                                        }

                                        $jumlahPcs = (float) (Angka::parse($get('jumlah_pcs')) ?? 0);

                                        return 'Rp ' . number_format($jumlahPcs * (float) $harga->harga_beli_per_pcs, 0, ',', '.');
                                    })
                                    ->color(function (Get $get): ?string {
                                        $subkontraktorId = $get('../../subkontraktor_id');
                                        $artikelId = ArtikelVariant::find($get('artikel_variant_id'))?->artikel_id;

                                        return static::cariHargaBeli($subkontraktorId, $artikelId) ? null : 'danger';
                                    }),

                                // Section "Tandai ke rencana produksi" PER BARIS -- lihat
                                // dokblok class ini kenapa di dalam item (bukan di luar
                                // Repeater seperti CreateProduksiHarian).
                                Section::make('Tandai ke rencana produksi (opsional)')
                                    ->columns(2)
                                    ->columnSpanFull()
                                    ->schema([
                                        Select::make('target_produksi_id')
                                            ->label('Target Produksi')
                                            ->options(function (Get $get): array {
                                                $variantId = $get('artikel_variant_id');

                                                return TargetProduksi::query()
                                                    ->where('status', 'aktif')
                                                    ->when($variantId, fn (Builder $q) => $q->where('artikel_variant_id', $variantId))
                                                    ->with('artikelVariant')
                                                    ->get()
                                                    ->mapWithKeys(fn (TargetProduksi $target): array => [
                                                        $target->id => "{$target->artikelVariant->nama_lengkap} — target {$target->jumlah_target} pcs",
                                                    ])
                                                    ->all();
                                            })
                                            ->searchable()
                                            ->live()
                                            ->nullable(),
                                        Select::make('pesanan_id')
                                            ->label('Pesanan')
                                            ->relationship(
                                                name: 'pesanan',
                                                titleAttribute: 'id',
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
                            ]),

                        Placeholder::make('preview_total')
                            ->label('Total Keseluruhan')
                            ->content(function (Get $get): string {
                                $subkontraktorId = $get('subkontraktor_id');
                                $total = 0;

                                foreach ($get('items') ?? [] as $item) {
                                    $variantId = $item['artikel_variant_id'] ?? null;

                                    if (! $variantId) {
                                        continue;
                                    }

                                    $artikelId = ArtikelVariant::find($variantId)?->artikel_id;
                                    $harga = static::cariHargaBeli($subkontraktorId, $artikelId);

                                    if (! $harga) {
                                        continue;
                                    }

                                    $jumlahPcs = (float) (Angka::parse($item['jumlah_pcs'] ?? null) ?? 0);
                                    $total += $jumlahPcs * (float) $harga->harga_beli_per_pcs;
                                }

                                return 'Rp ' . number_format($total, 0, ',', '.');
                            })
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Cari SubkontraktorArtikelHarga yang cocok subkontraktor_id+artikel_id -- persis logika
     * ProduksiEksternalForm::cariHargaBeli() asli (dan ProduksiEksternal::creating()), supaya
     * preview di form + validasi proaktif di handleRecordCreation() selalu konsisten dengan
     * harga yang BENERAN akan dikunci saat disimpan. Tidak reuse method PRIVATE milik
     * ProduksiEksternalForm (beda class, signature-nya juga beda -- di sana terima Get,
     * karena field-nya di level form utama; di sini terima ID mentah karena dipanggil dari
     * DUA konteks: closure form (,via Get) dan loop PHP biasa di handleRecordCreation()).
     */
    private static function cariHargaBeli(?int $subkontraktorId, ?int $artikelId): ?SubkontraktorArtikelHarga
    {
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

    /**
     * Menggantikan perilaku default (1 form = 1 record) -- di sini 1 submit membuat BANYAK
     * baris ProduksiEksternal sekaligus, satu per item Repeater 'items', semuanya pakai
     * subkontraktor_id + tanggal yang sama dari header.
     *
     * Validasi harga SEMUA baris dilakukan PROAKTIF di sini SEBELUM satu pun baris ditulis --
     * closure ->rule() di form (atas) SUDAH menahan submit kalau ada baris bermasalah SAAT
     * user mengisi form lewat jalur normal (sudah dibuktikan lewat test: menghapus blok ini
     * SAJA tidak membuat test "1 baris belum ada harga -> semua ditolak, 0 tersimpan" gagal,
     * karena ->rule() sudah menahannya duluan di lapisan validasi form, SEBELUM
     * handleRecordCreation() ini sempat dipanggil sama sekali). Guard di sini tetap
     * dipertahankan sebagai lapis kedua (pola sama dengan CreatePemakaianBahanHarian) untuk
     * jalur yang TIDAK melalui validasi form normal -- race condition harga dihapus di antara
     * form di-submit dan baris mulai ditulis, atau method ini dipanggil dari luar siklus form
     * Livewire biasa -- bukan karena ada celah nyata yang terbukti gagal di jalur normal.
     * Intinya sama: proses TIDAK PERNAH boleh jalan sebagian (mis. 2 baris berhasil, baris
     * ke-3 gagal di tengah loop lalu melempar RuntimeException mentah dari
     * ProduksiEksternal::creating() setelah 2 baris pertama SUDAH terlanjur tersimpan).
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $items = $data['items'] ?? [];

        if (empty($items)) {
            Notification::make()
                ->title('Belum ada artikel yang ditambahkan')
                ->body('Tambahkan minimal satu baris artikel sebelum menyimpan.')
                ->danger()
                ->send();

            throw (new Halt())->rollBackDatabaseTransaction();
        }

        $subkontraktorId = $data['subkontraktor_id'];
        $tanggal = $data['tanggal'];

        // Validasi PROAKTIF: cek harga tersedia untuk SEMUA baris dulu, kumpulkan SEMUA baris
        // yang bermasalah (bukan berhenti di baris bermasalah PERTAMA) supaya pesan error
        // sekali tunjuk semua yang perlu diperbaiki user, tidak perlu coba-submit berkali-kali.
        $barisBermasalah = [];

        foreach ($items as $index => $item) {
            $variant = ArtikelVariant::find($item['artikel_variant_id'] ?? null);
            $namaBaris = $variant?->nama_lengkap ?? ('Baris #' . ($index + 1));

            if (! $variant) {
                $barisBermasalah[] = "{$namaBaris}: artikel belum dipilih";

                continue;
            }

            if (! static::cariHargaBeli($subkontraktorId, $variant->artikel_id)) {
                $barisKe = $index + 1;
                $barisBermasalah[] = "Baris #{$barisKe} ({$namaBaris}): harga beli belum terdaftar";
            }
        }

        if (! empty($barisBermasalah)) {
            Notification::make()
                ->title('Sebagian artikel belum punya harga beli terdaftar')
                ->body(
                    'Submit dibatalkan, TIDAK ADA yang tersimpan, supaya tidak ada kiriman yang tercatat sebagian. '
                    . 'Perbaiki dulu: ' . implode('; ', $barisBermasalah)
                )
                ->danger()
                ->persistent()
                ->send();

            throw (new Halt())->rollBackDatabaseTransaction();
        }

        // Baru sampai sini kalau SEMUA baris sudah lolos validasi harga -- aman untuk mulai
        // menulis. create() satu-satu di dalam loop (BUKAN insert() massal) supaya model
        // event ProduksiEksternal::creating() (mengunci harga_beli_per_pcs_saat_itu &
        // subtotal PER BARIS) tetap terpicu normal untuk setiap baris -- insert() massal
        // melewati Eloquent model events sama sekali.
        //
        // DB::transaction() eksplisit di sini WALAUPUN Filament CreateRecord::create() sendiri
        // SUDAH membungkus seluruh alur (termasuk pemanggilan handleRecordCreation() ini)
        // dalam transaction juga -- sudah dibuktikan lewat test rollback (item kedua gagal
        // FK constraint, item pertama tetap ikut rollback) bahwa transaction bawaan itu
        // SENDIRIAN sudah cukup, menghapus baris DB::transaction() ini tidak membuat test
        // itu gagal. Transaction eksplisit ini murni pertahanan berlapis + mendokumentasikan
        // niat dengan jelas di titik yang benar (pola yang sama seperti catatan di
        // CreateProduksiHarian::handleRecordCreation()) -- dipertahankan sesuai permintaan,
        // bukan karena ada celah nyata yang terbukti di jalur normal.
        $records = DB::transaction(function () use ($items, $subkontraktorId, $tanggal): \Illuminate\Support\Collection {
            return collect($items)->map(fn (array $item): ProduksiEksternal => ProduksiEksternal::create([
                'subkontraktor_id' => $subkontraktorId,
                'tanggal' => $tanggal,
                'artikel_variant_id' => $item['artikel_variant_id'],
                'jumlah_pcs' => Angka::parse($item['jumlah_pcs']),
                'target_produksi_id' => $item['target_produksi_id'] ?? null,
                'pesanan_id' => $item['pesanan_id'] ?? null,
            ]));
        });

        $this->jumlahRecordDibuat = $records->count();

        return $records->first();
    }

    protected function getCreatedNotification(): ?Notification
    {
        $jumlah = $this->jumlahRecordDibuat;

        return Notification::make()
            ->success()
            ->title("{$jumlah} kiriman vendor berhasil dicatat.");
    }

    // Default Filament mengarahkan ke halaman edit record yang baru dibuat setelah create.
    // Di sini diarahkan balik ke index supaya alur "simpan -> kembali ke daftar" lebih sesuai
    // kebiasaan pengguna dan konsisten dengan resource lain -- terlebih di sini "record yang
    // baru dibuat" cuma baris PERTAMA dari beberapa baris yang sebenarnya tersimpan, jadi
    // redirect ke edit satu baris itu saja akan membingungkan.
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
