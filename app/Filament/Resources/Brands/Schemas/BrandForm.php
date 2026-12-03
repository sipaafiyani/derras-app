<?php

namespace App\Filament\Resources\Brands\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BrandForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Brand')
                    ->columns(2)
                    ->schema([
                        TextInput::make('nama_brand')
                            ->required(),
                        TextInput::make('kontak')
                            ->nullable(),
                    ]),
            ]);
    }
}
