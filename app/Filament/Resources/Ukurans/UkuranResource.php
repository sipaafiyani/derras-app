<?php

namespace App\Filament\Resources\Ukurans;

use App\Filament\Resources\Ukurans\Pages\CreateUkuran;
use App\Filament\Resources\Ukurans\Pages\EditUkuran;
use App\Filament\Resources\Ukurans\Pages\ListUkurans;
use App\Filament\Resources\Ukurans\Schemas\UkuranForm;
use App\Filament\Resources\Ukurans\Tables\UkuransTable;
use App\Models\Ukuran;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class UkuranResource extends Resource
{
    protected static ?string $model = Ukuran::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsPointingOut;

    protected static string|UnitEnum|null $navigationGroup = 'Data Master';

    protected static ?string $modelLabel = 'Ukuran';

    protected static ?string $pluralModelLabel = 'Ukuran';

    public static function form(Schema $schema): Schema
    {
        return UkuranForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UkuransTable::configure($table);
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
            'index' => ListUkurans::route('/'),
            'create' => CreateUkuran::route('/create'),
            'edit' => EditUkuran::route('/{record}/edit'),
        ];
    }
}
