<?php

namespace App\Filament\Resources\TagihanBrandRecords\Schemas;

use App\Models\InvoiceBrand;
use App\Models\TagihanBrandRecord;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class TagihanBrandRecordForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Tagihan Batch')
                    ->columns(2)
                    ->schema([
                        Select::make('brand_id')
                            ->relationship('brand', 'nama_brand')
                            ->searchable()
                            ->preload()
                            ->live()
                            // Ganti brand -> daftar invoice yang relevan otomatis berubah,
                            // reset invoice yang mungkin sudah dipilih dari brand LAMA supaya
                            // tidak ikut ke-submit menunjuk invoice brand yang salah.
                            ->afterStateUpdated(fn (Set $set) => $set('invoice_ids', []))
                            ->required(),
                        DatePicker::make('tanggal_buat')
                            ->label('Tanggal Dibuat')
                            ->default(now())
                            // WAJIB terisi -- ini yang membedakan baris "batch invoice" BARU
                            // (Resource ini) dari baris "rekap periode" LAMA (tanggal_buat
                            // null, milik App\Filament\Pages\TagihanBrand). Lihat dokblok
                            // App\Models\TagihanBrandRecord.
                            ->required(),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),

                Section::make('Invoice yang Digabung')
                    ->description('Pilih invoice (InvoiceBrand) brand ini yang belum tergabung ke batch tagihan manapun untuk digabungkan ke sini.')
                    ->schema([
                        // Field VIRTUAL (bukan kolom asli di tagihan_brands) -- pola sama
                        // persis dengan warna_ids/ukuran_ids di ArtikelForm: ->dehydrated(false)
                        // di sini, lalu diproses manual lewat $record->invoices()->sync() di
                        // CreateTagihanBrandRecord::afterCreate()/EditTagihanBrandRecord::
                        // afterSave() (baca dari $this->form->getRawState(), BUKAN dari $data
                        // yang sudah difilter dehidrasi -- lihat dokblok CreateArtikel).
                        Select::make('invoice_ids')
                            ->label('Invoice')
                            ->hiddenLabel()
                            ->multiple()
                            ->options(function (Get $get, ?TagihanBrandRecord $record): array {
                                $brandId = $get('brand_id');

                                if (! $brandId) {
                                    return [];
                                }

                                return InvoiceBrand::query()
                                    ->where('brand_id', $brandId)
                                    // Invoice yang dibatalkan (lihat InvoiceBrand::getSudahDibatalkanAttribute())
                                    // tidak pernah relevan untuk digabung ke batch manapun --
                                    // dikecualikan langsung di query, tidak perlu ->filter()
                                    // PHP seperti sudah_ditagih di bawah (sudah_ditagih murni
                                    // accessor, dibatalkan_at kolom asli, jadi lebih efisien
                                    // difilter di DB).
                                    ->whereNull('dibatalkan_at')
                                    ->get()
                                    // Invoice yang belum tergabung ke batch manapun, ATAU
                                    // yang sudah tergabung tapi ke batch INI SENDIRI (supaya
                                    // saat Edit, invoice yang sudah dipilih sebelumnya tetap
                                    // muncul di daftar & tetap tercentang -- bukan hilang
                                    // begitu saja karena "sudah ditagih").
                                    ->filter(fn (InvoiceBrand $invoice): bool => ! $invoice->sudah_ditagih
                                        || $invoice->tagihanBrand?->id === $record?->id)
                                    ->sortByDesc('tanggal_tagihan')
                                    ->mapWithKeys(fn (InvoiceBrand $invoice): array => [
                                        $invoice->id => "{$invoice->nomor_tagihan} — Rp "
                                            . number_format($invoice->total_nilai_tagihan, 0, ',', '.'),
                                    ])
                                    ->all();
                            })
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required()
                            ->disabled(fn (Get $get): bool => blank($get('brand_id')))
                            ->helperText('Cuma invoice brand yang dipilih di atas, dan belum tergabung ke batch tagihan lain, yang muncul di sini.')
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?TagihanBrandRecord $record) {
                                if ($record) {
                                    $component->state($record->invoices()->pluck('invoice_brands.id')->all());
                                }
                            }),
                        Placeholder::make('total_preview')
                            ->label('Total Tagihan Gabungan (preview)')
                            ->content(function (Get $get): string {
                                $ids = $get('invoice_ids') ?? [];

                                if (empty($ids)) {
                                    return 'Rp 0';
                                }

                                $total = InvoiceBrand::query()
                                    ->whereIn('id', $ids)
                                    ->get()
                                    ->sum(fn (InvoiceBrand $invoice): float => $invoice->total_nilai_tagihan);

                                return 'Rp ' . number_format($total, 0, ',', '.');
                            }),
                    ]),
            ]);
    }
}
