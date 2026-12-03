<?php

namespace App\Filament\Resources\StokOpnames\Schemas;

use App\Models\Brand;
use App\Models\StokOpname;
use App\Support\Angka;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class StokOpnameForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Opname')
                    ->columns(2)
                    ->schema([
                        TextInput::make('nomor')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('Otomatis saat disimpan')
                            ->visible(fn (?StokOpname $record): bool => $record !== null),
                        DatePicker::make('tanggal')
                            ->default(now())
                            ->required()
                            ->disabled(fn (?StokOpname $record): bool => $record?->sudah_selesai ?? false),
                        Select::make('brand_id')
                            ->label('Brand')
                            ->options(fn (): array => Brand::query()->orderBy('nama_brand')->pluck('nama_brand', 'id')->all())
                            ->searchable()
                            ->placeholder('Semua brand')
                            ->helperText('Kosongkan untuk opname semua brand. Menentukan varian mana yang di-"Generate Detail".')
                            ->disabled(fn (?StokOpname $record): bool => $record?->details()->exists() ?? false),
                        Placeholder::make('status_label')
                            ->label('Status')
                            ->content(fn (?StokOpname $record): string => match ($record?->status) {
                                'selesai' => 'Selesai — sudah membuat penyesuaian stok',
                                'draft' => 'Draft — belum difinalisasi',
                                default => 'Draft (baru)',
                            })
                            ->visible(fn (?StokOpname $record): bool => $record !== null),
                        // Total nilai stok HASIL OPNAME (bukan nilai penyesuaian/delta) --
                        // SUM(stok_fisik x harga_satuan) cuma dari baris yang sudah dihitung
                        // (stok_fisik terisi); baris yang masih NULL tidak ikut disebut
                        // (lihat StokOpnameDetail::getNilaiFisikAttribute()).
                        Placeholder::make('total_nilai_fisik')
                            ->label('Total Nilai (Stok Fisik × Harga Jual)')
                            ->content(function (?StokOpname $record): string {
                                if (! $record) {
                                    return '-';
                                }

                                $total = $record->details()
                                    ->whereNotNull('stok_fisik')
                                    ->with('artikelVariant.artikel')
                                    ->get()
                                    ->sum(fn ($detail) => $detail->nilai_fisik);

                                return Angka::rupiah($total) ?? 'Rp 0';
                            })
                            ->visible(fn (?StokOpname $record): bool => $record !== null),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull()
                            ->disabled(fn (?StokOpname $record): bool => $record?->sudah_selesai ?? false),
                    ]),
            ]);
    }
}
