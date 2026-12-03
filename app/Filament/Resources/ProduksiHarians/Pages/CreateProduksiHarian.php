<?php

namespace App\Filament\Resources\ProduksiHarians\Pages;

use App\Filament\Forms\Components\AngkaInput;
use App\Filament\Resources\ProduksiHarians\ProduksiHarianResource;
use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\Pegawai;
use App\Models\Pesanan;
use App\Models\ProduksiHarian;
use App\Models\TargetProduksi;
use App\Support\Angka;
use App\Support\ArtikelVariantCascade;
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

class CreateProduksiHarian extends CreateRecord
{
    protected static string $resource = ProduksiHarianResource::class;

    /**
     * Dipakai di getCreatedNotification() -- diisi di handleRecordCreation() karena
     * record yang tersimpan sudah lebih dari satu, jadi rincian jumlah/nama pegawai/tanggal
     * untuk notifikasi tidak bisa lagi diambil dari $this->record tunggal seperti bawaan
     * Filament.
     */
    private int $jumlahRecordDibuat = 0;

    private ?string $namaPegawaiUntukNotifikasi = null;

    private ?string $tanggalUntukNotifikasi = null;

    /**
     * Form khusus create ini SENGAJA beda dari ProduksiHarianForm (yang dipakai Edit) --
     * pola yang sama persis dengan CreatePemakaianBahanHarian: di lapangan, satu pegawai
     * dalam satu hari sering mengerjakan lebih dari satu artikel, jadi header
     * (pegawai_id + tanggal) ditaruh sekali, lalu Repeater 'artikel_items' berisi baris
     * brand+artikel+warna+ukuran+jumlah_pcs per artikel.
     *
     * Repeater 'artikel_items' TIDAK di-relationship() -- produksi_harians itu sendiri
     * row-per-kombinasi (bukan header-detail dengan tabel anak terpisah), jadi tidak ada
     * tabel detail untuk di-bind. State Repeater ini murni array sementara di form, dipecah
     * manual di handleRecordCreation() jadi banyak baris ProduksiHarian sekaligus. Struktur
     * tabel produksi_harians TIDAK berubah sama sekali -- ini murni perubahan cara input.
     *
     * Karena Repeater ini cuma dipakai di Create (bukan hasil hydrate dari record yang
     * sudah ada), field-field cascade di dalamnya tidak perlu afterStateHydrated() seperti
     * di ProduksiHarianForm/PengirimanForm -- setiap kali form Create dibuka (atau di-reset
     * lewat "Create & create another"), Repeater selalu mulai dari 1 item kosong.
     */
    public function form(Schema $schema): Schema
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
                            // kode_pegawai sudah diisi, cuma nama kalau belum. Pola sama
                            // persis dengan ProduksiHarianForm (dipakai Edit) -- lihat
                            // catatan lengkap di sana kenapa searchable() perlu diarahkan
                            // ke 2 kolom.
                            ->getOptionLabelFromRecordUsing(fn (Pegawai $record): string => filled($record->kode_pegawai)
                                ? "{$record->kode_pegawai} - {$record->nama}"
                                : $record->nama)
                            ->searchable(['kode_pegawai', 'nama'])
                            ->preload()
                            ->required(),
                        DatePicker::make('tanggal')
                            ->default(now())
                            ->required(),
                    ]),

                Section::make('Daftar Artikel yang Dikerjakan')
                    ->schema([
                        Repeater::make('artikel_items')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah Artikel')
                            ->minItems(1)
                            ->defaultItems(1)
                            // ->live() supaya tambah/hapus/ubah card ikut me-refresh Placeholder
                            // "Total Keseluruhan Subtotal" di bawah Repeater.
                            ->live()
                            ->itemLabel(fn (?int $index): string => 'Artikel #' . (($index ?? 0) + 1))
                            ->extraAttributes(['class' => 'fi-repeater-scroll'])
                            ->columns(2)
                            ->columnSpanFull()
                            ->schema([
                                // Empat Select berjenjang: Brand -> Artikel -> Warna -> Ukuran,
                                // semuanya SESAMA SIBLING di level ITEM Repeater yang sama (beda
                                // dari ProduksiHarianForm, di sana Brand ada di LUAR Repeater) --
                                // jadi $get()/$set() antar field cascade ini TIDAK butuh prefix
                                // '../' apa pun.
                                Select::make('brand_id')
                                    ->label('Brand')
                                    ->options(fn (): array => Brand::query()->orderBy('nama_brand')->pluck('nama_brand', 'id')->all())
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->required()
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
                                    ->required(),
                                AngkaInput::make('jumlah_pcs')
                                    ->live(onBlur: true)
                                    ->required(),
                                Placeholder::make('preview_subtotal_item')
                                    ->label('Preview Subtotal')
                                    ->content(function (Get $get): string {
                                        $jumlahPcs = (float) (Angka::parse($get('jumlah_pcs')) ?? 0);
                                        $upahPerPcs = (float) (ArtikelVariant::find($get('artikel_variant_id'))?->artikel?->upah_jahit_per_pcs ?? 0);

                                        return 'Rp ' . number_format($jumlahPcs * $upahPerPcs, 0, ',', '.');
                                    }),
                            ]),

                        Placeholder::make('preview_total_subtotal')
                            ->label('Total Keseluruhan Subtotal')
                            ->content(function (Get $get): string {
                                $total = 0;

                                foreach ($get('artikel_items') ?? [] as $item) {
                                    $variantId = $item['artikel_variant_id'] ?? null;

                                    if (! $variantId) {
                                        continue;
                                    }

                                    $jumlahPcs = (float) (Angka::parse($item['jumlah_pcs'] ?? null) ?? 0);
                                    $upahPerPcs = (float) (ArtikelVariant::find($variantId)?->artikel?->upah_jahit_per_pcs ?? 0);

                                    $total += $jumlahPcs * $upahPerPcs;
                                }

                                return 'Rp ' . number_format($total, 0, ',', '.');
                            })
                            ->columnSpanFull(),
                    ]),

                // Sama seperti di ProduksiHarianForm -- keduanya opsional, dan independen
                // satu sama lain. Di sini SENGAJA jadi penanda untuk SEMUA record yang
                // dihasilkan dari satu kali submit (bukan per-item Repeater) -- filter
                // target_produksi_id ke SATU artikel_variant_id (seperti di
                // ProduksiHarianForm) sudah tidak relevan lagi karena satu submit bisa
                // mencakup banyak varian yang berbeda-beda sekaligus, jadi cukup difilter
                // "aktif" saja; admin memilih target/pesanan yang sesuai secara manual dari
                // labelnya.
                Section::make('Tandai ke rencana produksi (opsional)')
                    ->columns(2)
                    ->schema([
                        Select::make('target_produksi_id')
                            ->label('Target Produksi')
                            ->relationship(
                                name: 'targetProduksi',
                                titleAttribute: 'id',
                                modifyQueryUsing: fn (Builder $query) => $query->where('status', 'aktif'),
                            )
                            ->getOptionLabelFromRecordUsing(
                                fn (TargetProduksi $record): string => "{$record->artikelVariant->nama_lengkap} — target {$record->jumlah_target} pcs",
                            )
                            ->searchable()
                            ->preload()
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
            ]);
    }

    /**
     * Menggantikan perilaku default (1 form = 1 record) -- di sini 1 submit membuat BANYAK
     * baris ProduksiHarian sekaligus, satu per item Repeater 'artikel_items', semuanya
     * pakai pegawai_id + tanggal yang sama dari header, dan target_produksi_id/pesanan_id
     * yang sama dari section penanda.
     *
     * DB::transaction() eksplisit di sini WALAUPUN Filament CreateRecord::create() sendiri
     * SUDAH membungkus seluruh alur (termasuk pemanggilan handleRecordCreation() ini) dalam
     * transaction juga (lihat beginDatabaseTransaction()/rollBackDatabaseTransaction() di
     * vendor/filament/filament/src/Resources/Pages/CreateRecord.php) -- sudah dibuktikan
     * lewat test rollback (lihat berkas test sementara yang dipakai saat mengembangkan fitur
     * ini) bahwa transaction bawaan itu SENDIRIAN sudah cukup membuat SEMUA baris rollback
     * kalau ada satu item yang gagal (mis. lolos validasi form tapi gagal di DB). Transaction
     * eksplisit ini murni pertahanan berlapis + mendokumentasikan niat secara eksplisit di
     * titik yang benar (bukan mengandalkan pembaca kode tahu detail internal Filament) --
     * SENGAJA dipertahankan sesuai permintaan, bukan karena tanpanya ada celah nyata yang
     * terbukti di sini.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $items = $data['artikel_items'] ?? [];

        // Submit kosong SEBENARNYA sudah ditolak lebih awal oleh ->minItems(1) di Repeater
        // (form validation gagal SEBELUM handleRecordCreation() ini dipanggil sama sekali --
        // sudah dibuktikan lewat test: ->call('create') dengan artikel_items kosong berhenti
        // di ->assertHasFormErrors(['artikel_items']), tidak pernah sampai ke baris ini).
        // Guard ini murni jaring pengaman kedua kalau suatu saat minItems(1) di atas
        // terlepas/berubah tanpa sengaja, atau method ini dipanggil dari jalur lain di luar
        // submit form biasa -- pola yang sama dengan CreatePemakaianBahanHarian.
        if (empty($items)) {
            Notification::make()
                ->title('Belum ada artikel yang ditambahkan')
                ->body('Tambahkan minimal satu baris artikel sebelum menyimpan.')
                ->danger()
                ->send();

            throw (new Halt())->rollBackDatabaseTransaction();
        }

        $pegawaiId = $data['pegawai_id'];
        $tanggal = $data['tanggal'];
        $targetProduksiId = $data['target_produksi_id'] ?? null;
        $pesananId = $data['pesanan_id'] ?? null;

        $records = DB::transaction(function () use ($items, $pegawaiId, $tanggal, $targetProduksiId, $pesananId): \Illuminate\Support\Collection {
            return collect($items)->map(fn (array $item): ProduksiHarian => ProduksiHarian::create([
                'pegawai_id' => $pegawaiId,
                'tanggal' => $tanggal,
                // AngkaInput sudah dehydrateStateUsing(Angka::parse(...)) sendiri (lihat
                // App\Filament\Forms\Components\AngkaInput), jadi 'jumlah_pcs' di $data di
                // sini SUDAH berupa angka murni, bukan string "1.000" -- Angka::parse() di
                // sini idempoten/defensif saja, bukan keharusan.
                'artikel_variant_id' => $item['artikel_variant_id'],
                'jumlah_pcs' => Angka::parse($item['jumlah_pcs']),
                'target_produksi_id' => $targetProduksiId,
                'pesanan_id' => $pesananId,
            ]));
        });

        $this->jumlahRecordDibuat = $records->count();
        $this->namaPegawaiUntukNotifikasi = Pegawai::find($pegawaiId)?->nama;
        $this->tanggalUntukNotifikasi = Carbon::parse($tanggal)->translatedFormat('d M Y');

        // Filament CreateRecord butuh SATU Model sebagai return value (dipakai untuk
        // event RecordCreated/RecordSaved & redirect setelahnya), meski sebenarnya banyak
        // record dibuat di transaksi ini -- record pertama dipilih semata sebagai
        // representasi, bukan berarti record lainnya kurang valid.
        return $records->first();
    }

    protected function getCreatedNotification(): ?Notification
    {
        $jumlah = $this->jumlahRecordDibuat;

        return Notification::make()
            ->success()
            ->title(
                "{$jumlah} entri produksi harian berhasil disimpan untuk "
                . "{$this->namaPegawaiUntukNotifikasi}, {$this->tanggalUntukNotifikasi}."
            );
    }

    /**
     * Dipanggil Filament sebelum form di-reset ulang saat "Create & create another" --
     * nilai yang dikembalikan di sini di-merge KEMBALI ke raw state SETELAH form
     * di-fill() ke kondisi kosong bawaan (lihat CreateRecord::create() di vendor). Jadi
     * Repeater 'artikel_items' otomatis balik ke 1 item kosong (default bawaan fill()),
     * SEMENTARA pegawai_id & tanggal dipertahankan -- workflow paling umum adalah lanjut
     * input pegawai yang sama untuk tanggal berikutnya, atau pegawai lain di tanggal yang
     * sama, jadi mengosongkan keduanya tiap kali "create another" ditekan cuma menambah
     * klik yang tidak perlu.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function preserveFormDataWhenCreatingAnother(array $data): array
    {
        return [
            'pegawai_id' => $data['pegawai_id'] ?? null,
            'tanggal' => $data['tanggal'] ?? null,
        ];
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
