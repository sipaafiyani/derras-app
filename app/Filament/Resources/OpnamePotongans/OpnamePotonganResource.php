<?php

namespace App\Filament\Resources\OpnamePotongans;

use App\Filament\Resources\OpnamePotongans\Pages\CreateOpnamePotongan;
use App\Filament\Resources\OpnamePotongans\Pages\EditOpnamePotongan;
use App\Filament\Resources\OpnamePotongans\Pages\ListOpnamePotongans;
use App\Filament\Resources\OpnamePotongans\RelationManagers\DetailsRelationManager;
use App\Filament\Resources\OpnamePotongans\Schemas\OpnamePotonganForm;
use App\Filament\Resources\OpnamePotongans\Tables\OpnamePotongansTable;
use App\Models\OpnamePotongan;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class OpnamePotonganResource extends Resource
{
    protected static ?string $model = OpnamePotongan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Produksi Potongan';

    protected static ?string $modelLabel = 'Stok Opname Potongan';

    protected static ?string $pluralModelLabel = 'Stok Opname Potongan';

    public static function form(Schema $schema): Schema
    {
        return OpnamePotonganForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OpnamePotongansTable::configure($table);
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
            'index' => ListOpnamePotongans::route('/'),
            'create' => CreateOpnamePotongan::route('/create'),
            'edit' => EditOpnamePotongan::route('/{record}/edit'),
        ];
    }
}
