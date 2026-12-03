<?php

namespace App\Filament\Resources\Warnas;

use App\Filament\Resources\Warnas\Pages\CreateWarna;
use App\Filament\Resources\Warnas\Pages\EditWarna;
use App\Filament\Resources\Warnas\Pages\ListWarnas;
use App\Filament\Resources\Warnas\Schemas\WarnaForm;
use App\Filament\Resources\Warnas\Tables\WarnasTable;
use App\Models\Warna;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class WarnaResource extends Resource
{
    protected static ?string $model = Warna::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static string|UnitEnum|null $navigationGroup = 'Data Master';

    protected static ?string $modelLabel = 'Warna';

    protected static ?string $pluralModelLabel = 'Warna';

    public static function form(Schema $schema): Schema
    {
        return WarnaForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WarnasTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWarnas::route('/'),
            'create' => CreateWarna::route('/create'),
            'edit' => EditWarna::route('/{record}/edit'),
        ];
    }
}
