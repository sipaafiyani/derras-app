<?php

namespace App\Filament\Resources\OpnamePotongans\Schemas;

use App\Models\Brand;
use App\Models\OpnamePotongan;
use App\Models\PenyesuaianPotongan;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Modul Cutting & Sablon, Tahap 4 -- pola sama persis dengan StokOpnameForm, tambah 1
 * Select "jenis_stok" (WAJIB, tidak nullable seperti brand_id) yang tidak bisa diubah lagi
 * begitu ada baris detail -- sama seperti brand_id di StokOpnameForm, karena mengubahnya
 * di tengah jalan akan bikin stok_sistem yang sudah di-generate jadi salah layer.
 */
class OpnamePotonganForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Opname Potongan')
                    ->columns(2)
                    ->schema([
                        TextInput::make('nomor')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('Otomatis saat disimpan')
                            ->visible(fn (?OpnamePotongan $record): bool => $record !== null),
                        Select::make('jenis_stok')
                            ->label('Jenis Stok')
                            ->options(PenyesuaianPotongan::JENIS_STOK)
                            ->required()
                            ->disabled(fn (?OpnamePotongan $record): bool => $record?->details()->exists() ?? false)
                            ->helperText('1 sesi opname untuk SATU layer saja -- tidak bisa diganti setelah ada baris detail.'),
                        DatePicker::make('tanggal')
                            ->default(now())
                            ->required()
                            ->disabled(fn (?OpnamePotongan $record): bool => $record?->sudah_selesai ?? false),
                        Select::make('brand_id')
                            ->label('Brand')
                            ->options(fn (): array => Brand::query()->orderBy('nama_brand')->pluck('nama_brand', 'id')->all())
                            ->searchable()
                            ->placeholder('Semua brand')
                            ->helperText('Kosongkan untuk opname semua brand. Menentukan varian mana yang di-"Generate Detail".')
                            ->disabled(fn (?OpnamePotongan $record): bool => $record?->details()->exists() ?? false),
                        Placeholder::make('status_label')
                            ->label('Status')
                            ->content(fn (?OpnamePotongan $record): string => match ($record?->status) {
                                'selesai' => 'Selesai — sudah membuat penyesuaian stok',
                                'draft' => 'Draft — belum difinalisasi',
                                default => 'Draft (baru)',
                            })
                            ->visible(fn (?OpnamePotongan $record): bool => $record !== null),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull()
                            ->disabled(fn (?OpnamePotongan $record): bool => $record?->sudah_selesai ?? false),
                    ]),
            ]);
    }
}
