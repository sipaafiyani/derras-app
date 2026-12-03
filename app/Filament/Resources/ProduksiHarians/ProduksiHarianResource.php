<?php

namespace App\Filament\Resources\ProduksiHarians;

use App\Filament\Resources\ProduksiHarians\Pages\CreateProduksiHarian;
use App\Filament\Resources\ProduksiHarians\Pages\EditProduksiHarian;
use App\Filament\Resources\ProduksiHarians\Pages\ListProduksiHarians;
use App\Filament\Resources\ProduksiHarians\Schemas\ProduksiHarianForm;
use App\Filament\Resources\ProduksiHarians\Tables\ProduksiHariansTable;
use App\Models\ProduksiHarian;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ProduksiHarianResource extends Resource
{
    protected static ?string $model = ProduksiHarian::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Produksi & Pengiriman';

    protected static ?string $modelLabel = 'Produksi Harian';

    protected static ?string $pluralModelLabel = 'Produksi Harian';

    public static function form(Schema $schema): Schema
    {
        return ProduksiHarianForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProduksiHariansTable::configure($table);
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
            'index' => ListProduksiHarians::route('/'),
            'create' => CreateProduksiHarian::route('/create'),
            'edit' => EditProduksiHarian::route('/{record}/edit'),
        ];
    }
}
