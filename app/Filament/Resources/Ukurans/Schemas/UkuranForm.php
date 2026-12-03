<?php

namespace App\Filament\Resources\Ukurans\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UkuranForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Ukuran')
                    ->schema([
                        TextInput::make('nama_ukuran')
                            ->required()
                            ->unique(ignoreRecord: true),
                        AngkaInput::make('urutan')
                            ->nullable()
                            ->helperText('Menentukan urutan tampil (angka kecil tampil duluan). Kosongkan untuk urutan otomatis di akhir.'),
                    ]),
            ]);
    }
}
