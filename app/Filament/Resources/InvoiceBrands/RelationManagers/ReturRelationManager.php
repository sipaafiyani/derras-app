<?php

namespace App\Filament\Resources\InvoiceBrands\RelationManagers;

use App\Filament\Forms\Components\AngkaInput;
use App\Models\InvoiceBrand;
use App\Models\InvoiceBrandDetail;
use App\Models\InvoiceBrandDetailRetur;
use App\Support\Angka;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Tab "Retur" di halaman detail Invoice Brand -- fitur Retur Barang: barang sudah dikirim +
 * sudah di-invoice (InvoiceBrandDetail) tapi BELUM dibayar sama sekali, lalu sebagian
 * diretur. Lihat App\Models\InvoiceBrandDetailRetur untuk validasi lengkap.
 *
 * $relationship = 'retur' menunjuk InvoiceBrand::retur() (HasManyThrough) -- CUKUP untuk
 * LISTING (query/get didukung penuh oleh HasManyThrough), TAPI TIDAK BISA dipakai untuk
 * membuat baris baru lewat mekanisme create-relationship bawaan Filament (HasManyThrough
 * tidak mendukung ->create(), tidak ada foreign key langsung di model INI yang bisa
 * di-set). Makanya CreateAction di bawah SENGAJA pakai ->using() manual (bikin
 * InvoiceBrandDetailRetur::create() langsung, dibungkus DB::transaction()), bukan mengandalkan
 * default Filament yang akan memanggil $this->getRelationship()->create($data).
 */
class ReturRelationManager extends RelationManager
{
    protected static string $relationship = 'retur';

    protected static ?string $title = 'Retur';

    /**
     * Filament v4/v5 SECARA DEFAULT membuat RelationManager read-only di halaman ViewRecord
     * (lihat catatan yang sama di PembayaranRelationManager) -- di-override di sini karena
     * tab ini justru SATU-SATUNYA tempat mencatat retur baru.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Catat Retur')
                    ->columns(2)
                    ->schema([
                        Select::make('invoice_brand_detail_id')
                            ->label('Baris Tagihan')
                            ->options(function (): array {
                                /** @var InvoiceBrand $invoiceBrand */
                                $invoiceBrand = $this->getOwnerRecord();

                                // Cuma baris yang MASIH bisa diretur yang ditampilkan sebagai
                                // opsi -- qty_efektif > 0 (belum habis diretur) DAN
                                // qty_dibayar == 0 (belum ada pembayaran sama sekali, lihat
                                // InvoiceBrandDetailRetur::alasanTidakBisaDisimpan()) --
                                // supaya user tidak bisa memilih baris yang pasti ditolak.
                                return $invoiceBrand->detail
                                    ->filter(fn (InvoiceBrandDetail $detail): bool => $detail->qty_efektif > 0 && $detail->qty_dibayar === 0)
                                    ->mapWithKeys(fn (InvoiceBrandDetail $detail): array => [
                                        $detail->id => "{$detail->artikelVariant->nama_lengkap} (qty efektif: {$detail->qty_efektif} pcs)",
                                    ])
                                    ->all();
                            })
                            ->searchable()
                            ->live()
                            ->required()
                            ->columnSpanFull(),
                        Placeholder::make('qty_efektif_info')
                            ->label('Qty Efektif Saat Ini')
                            ->content(function (Get $get): string {
                                $detail = InvoiceBrandDetail::find($get('invoice_brand_detail_id'));

                                return $detail ? "{$detail->qty_efektif} pcs" : '-';
                            }),
                        AngkaInput::make('qty_retur')
                            ->label('Qty Retur')
                            ->live(onBlur: true)
                            ->required()
                            // Reuse InvoiceBrandDetailRetur::alasanTidakBisaDisimpan() -- sumber
                            // kebenaran yang sama dipakai lagi sebagai backup di model event
                            // 'creating', pola persis sama dengan validasi qty_dibayar
                            // PembayaranDetail/qty InvoiceBrandDetail.
                            ->rule(function (Get $get): Closure {
                                return function (string $attribute, $value, Closure $fail) use ($get) {
                                    $detail = InvoiceBrandDetail::find($get('invoice_brand_detail_id'));

                                    if (! $detail) {
                                        return;
                                    }

                                    $alasan = InvoiceBrandDetailRetur::alasanTidakBisaDisimpan($detail, (int) Angka::parse($value));

                                    if ($alasan !== null) {
                                        $fail($alasan);
                                    }
                                };
                            }),
                        DatePicker::make('tanggal_retur')
                            ->default(now())
                            ->required(),
                        Textarea::make('alasan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('tanggal_retur')
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('invoiceBrandDetail.artikelVariant.nama_lengkap')
                    ->label('Artikel'),
                TextColumn::make('qty_retur')
                    ->label('Qty Retur')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd(),
                TextColumn::make('tanggal_retur')
                    ->date()
                    ->sortable(),
                TextColumn::make('alasan')
                    ->placeholder('-')
                    ->limit(40),
                TextColumn::make('createdBy.name')
                    ->label('Dicatat oleh')
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('tanggal_retur', 'desc')
            ->headerActions([
                CreateAction::make()
                    ->label('Catat Retur')
                    // Lihat dokblok kelas ini -- $relationship 'retur' (HasManyThrough) tidak
                    // mendukung ->create(), jadi dibuat manual di sini. DB::transaction()
                    // eksplisit sesuai permintaan (satu INSERT saja secara alami sudah atomik,
                    // tapi dibungkus eksplisit untuk mendokumentasikan niat dengan jelas --
                    // pola yang sama dengan CreateProduksiHarian::handleRecordCreation()).
                    ->using(function (array $data): InvoiceBrandDetailRetur {
                        return DB::transaction(fn (): InvoiceBrandDetailRetur => InvoiceBrandDetailRetur::create([
                            'invoice_brand_detail_id' => $data['invoice_brand_detail_id'],
                            'qty_retur' => Angka::parse($data['qty_retur']),
                            'tanggal_retur' => $data['tanggal_retur'],
                            'alasan' => $data['alasan'] ?? null,
                        ]));
                    }),
            ])
            ->recordActions([
                // Sengaja TIDAK ada EditAction -- retur bersifat immutable setelah dibuat,
                // sama seperti pola Pembayaran/PembayaranDetail (kalau salah input, hapus
                // baris ini lalu catat retur baru). DeleteAction bawaan sudah cukup (langsung
                // $record->delete(), tidak lewat relasi 'retur' yang HasManyThrough -- delete
                // model langsung tidak butuh dukungan ->create() dari relasi apa pun).
                DeleteAction::make(),
            ])
            ->toolbarActions([
                //
            ]);
    }
}
