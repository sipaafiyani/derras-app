<?php

namespace App\Filament\Resources\Subkontraktors\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SubkontraktorForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Subkontraktor')
                    ->columns(2)
                    ->schema([
                        TextInput::make('nama_konveksi')
                            ->required(),
                        TextInput::make('kontak')
                            ->nullable(),
                        TextInput::make('alamat')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
