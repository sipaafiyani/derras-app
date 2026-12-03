<?php

namespace App\Filament\Resources\CuttingHarians\Schemas;

use App\Models\CuttingHarian;
use App\Models\Pegawai;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * Dipakai HANYA oleh EditCuttingHarian lewat CuttingHarianResource::form() -- form Create
 * SENGAJA punya form() sendiri (lihat CreateCuttingHarian), terpisah total dari sini, pola
 * sama persis dengan jebakan yang sudah didokumentasikan di CreateProduksiHarian (field yang
 * dipakai bareng Create+Edit harus di-update BARENGAN, field yang CUMA ada di salah satu
 * tidak perlu).
 *
 * pesanan_id SENGAJA tidak bisa diubah di sini (cuma ditampilkan via Placeholder) -- sekali
 * CuttingHarian dibuat, bahan & hasil potong (cutting_harian_bahans/cutting_harian_details,
 * diedit lewat RelationManager di EditCuttingHarian) sudah terikat ke PO itu; ganti PO di
 * tengah jalan akan bikin data tidak konsisten.
 */
class CuttingHarianForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Cutting Harian')
                    ->columns(2)
                    ->schema([
                        Placeholder::make('pesanan_info')
                            ->label('Pesanan (PO)')
                            ->content(fn (?CuttingHarian $record): string => $record?->pesanan?->label_ringkas ?? '-'),
                        Select::make('pegawai_id')
                            ->relationship(
                                name: 'pegawai',
                                titleAttribute: 'nama',
                                modifyQueryUsing: fn (Builder $query) => $query->where('status', 'aktif')->where('role_kerja', 'cutting'),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Pegawai $record): string => filled($record->kode_pegawai)
                                ? "{$record->kode_pegawai} - {$record->nama}"
                                : $record->nama)
                            ->searchable(['kode_pegawai', 'nama'])
                            ->preload()
                            ->required(),
                        DatePicker::make('tanggal')
                            ->required(),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
