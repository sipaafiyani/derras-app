<?php

namespace App\Filament\Resources\Subkontraktors;

use App\Filament\Resources\Subkontraktors\Pages\CreateSubkontraktor;
use App\Filament\Resources\Subkontraktors\Pages\EditSubkontraktor;
use App\Filament\Resources\Subkontraktors\Pages\ListSubkontraktors;
use App\Filament\Resources\Subkontraktors\RelationManagers\SubkontraktorArtikelHargasRelationManager;
use App\Filament\Resources\Subkontraktors\Schemas\SubkontraktorForm;
use App\Filament\Resources\Subkontraktors\Tables\SubkontraktorsTable;
use App\Models\Subkontraktor;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class SubkontraktorResource extends Resource
{
    protected static ?string $model = Subkontraktor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Data Master';

    protected static ?string $modelLabel = 'Vendor';

    protected static ?string $pluralModelLabel = 'Vendor';

    public static function form(Schema $schema): Schema
    {
        return SubkontraktorForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SubkontraktorsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            SubkontraktorArtikelHargasRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubkontraktors::route('/'),
            'create' => CreateSubkontraktor::route('/create'),
            'edit' => EditSubkontraktor::route('/{record}/edit'),
        ];
    }
}
