<?php

namespace App\Filament\Resources\StokOpnames;

use App\Filament\Resources\StokOpnames\Pages\CreateStokOpname;
use App\Filament\Resources\StokOpnames\Pages\EditStokOpname;
use App\Filament\Resources\StokOpnames\Pages\ListStokOpnames;
use App\Filament\Resources\StokOpnames\RelationManagers\DetailsRelationManager;
use App\Filament\Resources\StokOpnames\Schemas\StokOpnameForm;
use App\Filament\Resources\StokOpnames\Tables\StokOpnamesTable;
use App\Models\StokOpname;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class StokOpnameResource extends Resource
{
    protected static ?string $model = StokOpname::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Produksi & Pengiriman';

    protected static ?string $modelLabel = 'Stok Opname';

    protected static ?string $pluralModelLabel = 'Stok Opname';

    protected static ?int $navigationSort = 61;

    public static function form(Schema $schema): Schema
    {
        return StokOpnameForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StokOpnamesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            DetailsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStokOpnames::route('/'),
            'create' => CreateStokOpname::route('/create'),
            'edit' => EditStokOpname::route('/{record}/edit'),
        ];
    }
}
