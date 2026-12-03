<?php

namespace App\Filament\Resources\InvoiceBrands\RelationManagers;

use App\Filament\Forms\Components\AngkaInput;
use App\Filament\Schemas\PembayaranDetailRepeater;
use App\Models\InvoiceBrand;
use App\Models\Pembayaran;
use App\Support\Angka;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Ditempatkan di InvoiceBrandResource supaya muncul sebagai tab/section di halaman detail
 * InvoiceBrand -- tagihan_brand_id / invoice_brand_id TIDAK ditampilkan sebagai field
 * apapun di form (implisit dari owner record lewat ->relationship('pembayarans'), otomatis
 * ter-isi saat Repeater/record baru disimpan lewat RelationManager ini).
 */
class PembayaranRelationManager extends RelationManager
{
    protected static string $relationship = 'pembayarans';

    protected static ?string $title = 'Riwayat Pembayaran';

    /**
     * Filament v4/v5 SECARA DEFAULT membuat RelationManager read-only (CreateAction/
     * EditAction/DeleteAction semua otomatis di-deny) kalau ditampilkan di halaman
     * ViewRecord (lihat RelationManager::isReadOnly() bawaan -- panel property
     * $hasReadOnlyRelationManagersOnResourceViewPagesByDefault default TRUE). Tab ini SUDAH
     * TIDAK punya CreateAction lagi (lihat catatan di table() di bawah -- pembayaran cuma
     * boleh lewat Tagihan Batch sekarang), tapi DeleteAction masih perlu tetap bisa diklik
     * (bersih-bersih riwayat pembayaran LAMA kalau ada kesalahan input), jadi default
     * read-only itu tetap di-override di sini.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pembayaran')
                    ->columns(2)
                    ->schema([
                        Radio::make('mode')
                            ->label('Mode Pembayaran')
                            ->options([
                                'per_item' => 'Bayar per Item',
                                'nominal' => 'Bayar Nominal',
                            ])
                            ->descriptions([
                                'per_item' => 'Pilih item tagihan spesifik + qty (granular, per artikel).',
                                'nominal' => 'Bayar sejumlah nominal langsung ke tagihan, tanpa rincian per item.',
                            ])
                            ->default('per_item')
                            ->live()
                            ->required()
                            ->inline()
                            ->columnSpanFull()
                            ->afterStateUpdated(function (Set $set) {
                                $set('details', []);
                                $set('nominal_langsung', null);
                            }),
                        DatePicker::make('tanggal_bayar')
                            ->default(now())
                            ->required(),
                        Select::make('metode_bayar')
                            ->options([
                                'transfer' => 'Transfer',
                                'cash' => 'Cash',
                                'lainnya' => 'Lainnya',
                            ])
                            ->required(),
                        FileUpload::make('bukti_transfer')
                            ->label('Bukti Transfer')
                            ->directory('bukti-transfer')
                            ->nullable(),
                        Textarea::make('keterangan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
                Section::make('Alokasi Pembayaran')
                    ->visible(fn (Get $get): bool => $get('mode') === 'per_item')
                    ->schema([
                        // ID InvoiceBrand dari owner record RelationManager ini -- dibungkus
                        // closure supaya evaluasinya lazy, baru dijalankan saat form
                        // BENERAN dirender (bukan saat header actions didaftarkan).
                        PembayaranDetailRepeater::make(fn (): int => $this->getOwnerRecord()->id)
                            // Sama seperti PembayaranForm mandiri -- lihat dokblok lengkap di
                            // sana kenapa $get('mode') di sini pakai path POLOS (bukan relatif
                            // '../'), karena ->minItems()/->dehydrated() dikonfigurasi di
                            // komponen Repeater ITU SENDIRI, bukan di closure milik field DI
                            // DALAM item-nya.
                            ->minItems(fn (Get $get): int => $get('mode') === 'per_item' ? 1 : 0)
                            ->dehydrated(fn (Get $get): bool => $get('mode') === 'per_item'),
                    ]),
                Section::make('Nominal Pembayaran')
                    ->visible(fn (Get $get): bool => $get('mode') === 'nominal')
                    ->columns(2)
                    ->schema([
                        AngkaInput::rupiah('nominal_langsung')
                            ->label('Nominal Dibayar')
                            ->live(onBlur: true)
                            ->required(fn (Get $get): bool => $get('mode') === 'nominal')
                            ->dehydrated(fn (Get $get): bool => $get('mode') === 'nominal')
                            // Reuse Pembayaran::alasanTidakBisaDisimpanNominal() -- sumber
                            // kebenaran yang sama dipakai lagi sebagai backup di model event
                            // 'creating', pola persis sama dengan validasi qty_dibayar Mode
                            // Per Item.
                            ->rule(function (): Closure {
                                return function (string $attribute, $value, Closure $fail) {
                                    /** @var InvoiceBrand $invoiceBrand */
                                    $invoiceBrand = $this->getOwnerRecord();

                                    $alasan = Pembayaran::alasanTidakBisaDisimpanNominal($invoiceBrand, (float) Angka::parse($value));

                                    if ($alasan !== null) {
                                        $fail($alasan);
                                    }
                                };
                            }),
                        Placeholder::make('sisa_tagihan_info')
                            ->label('Sisa Tagihan')
                            ->content(function (): string {
                                /** @var InvoiceBrand $invoiceBrand */
                                $invoiceBrand = $this->getOwnerRecord();

                                return 'Rp ' . number_format($invoiceBrand->sisa_tagihan, 0, ',', '.');
                            }),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('tanggal_bayar')
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('nomor_kwitansi')
                    ->label('Nomor Kwitansi')
                    ->searchable(),
                TextColumn::make('tanggal_bayar')
                    ->date()
                    ->sortable(),
                TextColumn::make('mode')
                    ->label('Mode')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'nominal' => 'Nominal',
                        default => 'Per Item',
                    })
                    ->color(fn (string $state): string => $state === 'nominal' ? 'info' : 'gray'),
                TextColumn::make('metode_bayar')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'transfer' => 'Transfer',
                        'cash' => 'Cash',
                        default => 'Lainnya',
                    }),
                TextColumn::make('total_qty')
                    ->label('Total Qty Dibayar')
                    ->state(fn (Pembayaran $record): int => $record->total_qty)
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd(),
                TextColumn::make('total_nominal')
                    ->label('Total Nominal')
                    ->state(fn (Pembayaran $record): float => $record->total_nominal)
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd(),
                TextColumn::make('createdBy.name')
                    ->label('Dibuat oleh')
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('tanggal_bayar', 'desc')
            ->filters([
                //
            ])
            // Tab ini SENGAJA read-only -- invoice tidak lagi bisa dibayar langsung satu-satu
            // (kebijakan baru: pembayaran cuma boleh lewat Tagihan Batch, lihat
            // App\Filament\Resources\TagihanBrandRecords\RelationManagers\PembayaranRelationManager).
            // Tab ini tetap ada untuk menampilkan RIWAYAT pembayaran LAMA (alur invoice_brand_id
            // langsung, dari sebelum kebijakan ini berlaku) kalau ada, jadi CreateAction
            // dihapus total dari sini -- bukan cuma disembunyikan.
            ->headerActions([
                //
            ])
            ->recordActions([
                // ->url() (bukan ->action()/wire:click) supaya Filament merender ini
                // sebagai anchor <a href target="_blank"> sungguhan -- PDF benar-benar
                // buka tab baru & bisa langsung Ctrl+P, sama seperti pola tombol "Cetak
                // tagihan"/"Cetak rekap" yang sudah ada di project ini.
                Action::make('cetakKwitansi')
                    ->label('Cetak kwitansi')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (Pembayaran $record): string => route('laporan.kwitansi-pembayaran.cetak', $record))
                    ->openUrlInNewTab(),
                // Sengaja TIDAK ada EditAction -- pembayaran (qty_dibayar/nominal_dibayar)
                // bersifat immutable setelah dibuat, sama seperti pola firstOrCreate() untuk
                // mengunci total historis di TagihanBrandRecord/PeriodePembayaranSubkontraktor.
                // Kalau ada kesalahan input, jalan keluarnya hapus baris ini lalu buat baru.
                DeleteAction::make(),
            ])
            ->toolbarActions([
                //
            ]);
    }
}
