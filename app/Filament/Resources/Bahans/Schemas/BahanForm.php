<?php

namespace App\Filament\Resources\Bahans\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BahanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Bahan')
                    ->columns(2)
                    ->schema([
                        TextInput::make('nama_bahan')
                            ->required()
                            ->columnSpanFull(),
                        // TextInput bebas + datalist (bukan Select tetap) -- satuan bahan
                        // baku di lapangan cukup beragam (meter, pcs, kg, roll, yard, lusin,
                        // kodi, dst) dan tidak ada constraint enum di DB. Datalist kasih
                        // saran/autocomplete untuk satuan yang umum dipakai tanpa mengunci
                        // input ke daftar tetap -- lihat laporan keputusan desain.
                        TextInput::make('satuan')
                            ->required()
                            ->datalist(['meter', 'pcs', 'kg', 'roll', 'yard', 'lusin']),
                        AngkaInput::make('stok_minimum', desimalMaks: 4)
                            ->label('Stok Minimum')
                            ->required()
                            ->default(0)
                            ->helperText('Batas bawah sebelum bahan ditandai "stok menipis".'),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
