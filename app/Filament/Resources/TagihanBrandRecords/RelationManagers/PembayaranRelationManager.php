<?php

namespace App\Filament\Resources\TagihanBrandRecords\RelationManagers;

use App\Filament\Forms\Components\AngkaInput;
use App\Filament\Schemas\PembayaranDetailBatchRepeater;
use App\Models\Pembayaran;
use App\Models\TagihanBrandRecord;
use App\Support\Angka;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Versi BATCH dari App\Filament\Resources\InvoiceBrands\RelationManagers\PembayaranRelationManager
 * -- Pembayaran di sini mengacu ke tagihan_brand_id (owner record ini), bukan
 * invoice_brand_id. Mode Per Item di sini alokasinya per-INVOICE (lewat
 * PembayaranDetailBatchRepeater), bukan per-artikel.
 */
class PembayaranRelationManager extends RelationManager
{
    protected static string $relationship = 'pembayarans';

    protected static ?string $title = 'Riwayat Pembayaran';

    /**
     * Lihat dokblok isReadOnly() yang sama persis di
     * App\Filament\Resources\InvoiceBrands\RelationManagers\PembayaranRelationManager --
     * default Filament read-only di halaman ViewRecord perlu di-override supaya tombol
     * "Tambah Pembayaran" tetap bisa diklik.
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
                                'per_item' => 'Pilih invoice spesifik dalam batch ini + nominal (per invoice, bukan per artikel).',
                                'nominal' => 'Bayar sejumlah nominal langsung ke SELURUH batch, tanpa rincian per invoice.',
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
                Section::make('Alokasi per Invoice')
                    ->visible(fn (Get $get): bool => $get('mode') === 'per_item')
                    ->schema([
                        PembayaranDetailBatchRepeater::make(fn (): int => $this->getOwnerRecord()->id)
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
                            ->rule(function (): Closure {
                                return function (string $attribute, $value, Closure $fail) {
                                    /** @var TagihanBrandRecord $tagihanBrand */
                                    $tagihanBrand = $this->getOwnerRecord();

                                    $alasan = Pembayaran::alasanTidakBisaDisimpanNominalBatch($tagihanBrand, (float) Angka::parse($value));

                                    if ($alasan !== null) {
                                        $fail($alasan);
                                    }
                                };
                            }),
                        Placeholder::make('sisa_tagihan_info')
                            ->label('Sisa Tagihan Batch')
                            ->content(function (): string {
                                /** @var TagihanBrandRecord $tagihanBrand */
                                $tagihanBrand = $this->getOwnerRecord();

                                return 'Rp ' . number_format($tagihanBrand->sisa_belum_dibayar, 0, ',', '.');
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
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Pembayaran'),
            ])
            ->recordActions([
                Action::make('cetakKwitansi')
                    ->label('Cetak kwitansi')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (Pembayaran $record): string => route('laporan.kwitansi-pembayaran.cetak', $record))
                    ->openUrlInNewTab(),
                // Sengaja TIDAK ada EditAction -- pola immutable yang sama dengan
                // InvoiceBrands\RelationManagers\PembayaranRelationManager.
                DeleteAction::make(),
            ])
            ->toolbarActions([
                //
            ]);
    }
}
