<?php

namespace App\Filament\Resources\Warnas\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class WarnaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Warna')
                    ->schema([
                        TextInput::make('nama_warna')
                            ->required()
                            ->unique(ignoreRecord: true),
                    ]),
            ]);
    }
}
