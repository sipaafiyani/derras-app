<?php

namespace App\Filament\Resources\PemakaianBahanHarians\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Form ini dipakai untuk EDIT (satu baris pemakaian per record, sesuai struktur tabel
 * row-per-bahan) -- BUKAN untuk create. Halaman create punya form sendiri (lihat
 * CreatePemakaianBahanHarian::form()) berupa header (artikel+tanggal) + Repeater
 * multi-bahan dalam satu submit, karena satu kali input di lapangan biasanya mencatat
 * beberapa bahan sekaligus untuk artikel+tanggal yang sama.
 */
class PemakaianBahanHarianForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pemakaian Bahan')
                    ->columns(2)
                    ->schema([
                        Select::make('artikel_id')
                            ->relationship('artikel', 'nama_artikel')
                            ->searchable()
                            ->preload()
                            ->required(),
                        DatePicker::make('tanggal')
                            ->default(now())
                            ->required(),
                        Select::make('bahan_id')
                            ->relationship('bahan', 'nama_bahan')
                            ->searchable()
                            ->preload()
                            ->required(),
                        AngkaInput::make('jumlah_pakai', desimalMaks: 4)
                            ->label('Jumlah Terpakai')
                            ->required(),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
