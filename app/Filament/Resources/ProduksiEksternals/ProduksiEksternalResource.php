<?php

namespace App\Filament\Resources\ProduksiEksternals;

use App\Filament\Resources\ProduksiEksternals\Pages\CreateProduksiEksternal;
use App\Filament\Resources\ProduksiEksternals\Pages\EditProduksiEksternal;
use App\Filament\Resources\ProduksiEksternals\Pages\ListProduksiEksternals;
use App\Filament\Resources\ProduksiEksternals\Schemas\ProduksiEksternalForm;
use App\Filament\Resources\ProduksiEksternals\Tables\ProduksiEksternalsTable;
use App\Models\ProduksiEksternal;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ProduksiEksternalResource extends Resource
{
    protected static ?string $model = ProduksiEksternal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Produksi & Pengiriman';

    protected static ?string $modelLabel = 'Kiriman Vendor';

    protected static ?string $pluralModelLabel = 'Kiriman Vendor';

    public static function form(Schema $schema): Schema
    {
        return ProduksiEksternalForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProduksiEksternalsTable::configure($table);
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
            'index' => ListProduksiEksternals::route('/'),
            'create' => CreateProduksiEksternal::route('/create'),
            'edit' => EditProduksiEksternal::route('/{record}/edit'),
        ];
    }
}
