<?php

namespace App\Filament\Resources\InvoiceVendors\RelationManagers;

use App\Filament\Forms\Components\AngkaInput;
use App\Filament\Schemas\PembayaranVendorDetailRepeater;
use App\Models\InvoiceVendor;
use App\Models\PembayaranVendor;
use App\Support\Angka;
use Closure;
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
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Tab "Riwayat Pembayaran" di halaman detail Invoice Vendor -- paralel
 * App\Filament\Resources\InvoiceBrands\RelationManagers\PembayaranRelationManager, TAPI
 * (beda dari sisi brand yang sekarang read-only karena kebijakan batch) tab ini TETAP jadi
 * SATU-SATUNYA pintu masuk pembuatan PembayaranVendor -- tidak ada konsep batch di sisi
 * vendor, jadi tidak perlu "dimatikan" seperti sibling-nya di brand.
 */
class PembayaranVendorRelationManager extends RelationManager
{
    protected static string $relationship = 'pembayaranVendors';

    protected static ?string $title = 'Riwayat Pembayaran';

    /**
     * Tab ini disembunyikan TOTAL (bukan cuma tombol "Tambah Pembayaran"-nya saja) untuk
     * invoice yang sudah dibatalkan -- InvoiceVendor::batalkan() SENDIRI menolak berjalan
     * kalau total_dibayar > 0, jadi invoice yang sudah_dibatalkan SELALU juga tidak pernah
     * punya riwayat pembayaran apa pun untuk ditampilkan (tab yang cuma berisi tombol
     * Create tanpa satu baris riwayat pun cuma membingungkan, bukan berguna).
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var InvoiceVendor $ownerRecord */
        if ($ownerRecord->sudah_dibatalkan) {
            return false;
        }

        return parent::canViewForRecord($ownerRecord, $pageClass);
    }

    /**
     * Filament v4/v5 SECARA DEFAULT membuat RelationManager read-only di halaman ViewRecord
     * -- di-override di sini karena tab ini justru SATU-SATUNYA tempat mencatat pembayaran
     * baru (lihat dokblok class ini).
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
                                'nominal' => 'Bayar Nominal',
                                'per_item' => 'Bayar per Item',
                            ])
                            ->descriptions([
                                'nominal' => 'Bayar sejumlah nominal langsung ke tagihan, tanpa rincian per item.',
                                'per_item' => 'Pilih item tagihan spesifik + qty (granular, per artikel).',
                            ])
                            // Default 'nominal' (bukan 'per_item' seperti sibling-nya di
                            // brand) -- konsisten dengan default kolom di migration
                            // create_pembayaran_vendors_table, pembayaran ke vendor di
                            // lapangan lebih sering nominal langsung.
                            ->default('nominal')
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
                            ->directory('bukti-transfer-vendor')
                            ->nullable(),
                        Textarea::make('keterangan')
                            ->nullable()
                            ->columnSpanFull(),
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
                                    /** @var InvoiceVendor $invoiceVendor */
                                    $invoiceVendor = $this->getOwnerRecord();

                                    $alasan = PembayaranVendor::alasanTidakBisaDisimpanNominal($invoiceVendor, (float) Angka::parse($value));

                                    if ($alasan !== null) {
                                        $fail($alasan);
                                    }
                                };
                            }),
                        Placeholder::make('sisa_tagihan_info')
                            ->label('Sisa Tagihan')
                            ->content(function (): string {
                                /** @var InvoiceVendor $invoiceVendor */
                                $invoiceVendor = $this->getOwnerRecord();

                                return 'Rp ' . number_format($invoiceVendor->sisa_tagihan, 0, ',', '.');
                            }),
                    ]),
                Section::make('Alokasi Pembayaran')
                    ->visible(fn (Get $get): bool => $get('mode') === 'per_item')
                    ->schema([
                        PembayaranVendorDetailRepeater::make(fn (): int => $this->getOwnerRecord()->id)
                            ->minItems(fn (Get $get): int => $get('mode') === 'per_item' ? 1 : 0)
                            ->dehydrated(fn (Get $get): bool => $get('mode') === 'per_item'),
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
                TextColumn::make('total_qty')
                    ->label('Total Qty Dibayar')
                    ->state(fn (PembayaranVendor $record): int => $record->total_qty)
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd(),
                TextColumn::make('total_nominal')
                    ->label('Total Nominal')
                    ->state(fn (PembayaranVendor $record): float => $record->total_nominal)
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd(),
                TextColumn::make('metode_bayar')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'transfer' => 'Transfer',
                        'cash' => 'Cash',
                        default => 'Lainnya',
                    }),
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
                // HARUS dideklarasikan eksplisit -- Filament TIDAK otomatis menambahkan
                // CreateAction meski isReadOnly() sudah di-override ke false (lihat catatan
                // yang sama, dari sisi sebaliknya, di PembayaranRelationManager brand: yang
                // "menghapus CreateAction" di sana juga cuma menghapus baris
                // ->headerActions([CreateAction::make()]) ini, bukan mengandalkan mekanisme
                // otomatis apa pun).
                CreateAction::make(),
            ])
            ->recordActions([
                // Sengaja TIDAK ada EditAction -- qty/nominal immutable setelah dibuat, pola
                // sama dengan PembayaranRelationManager (brand). Kalau ada kesalahan input,
                // jalan keluarnya hapus baris ini lalu buat baru.
                DeleteAction::make(),
            ])
            ->toolbarActions([
                //
            ]);
    }
}
