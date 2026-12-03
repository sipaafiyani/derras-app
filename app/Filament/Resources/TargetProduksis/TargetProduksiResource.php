<?php

namespace App\Filament\Resources\TargetProduksis;

use App\Filament\Resources\TargetProduksis\Pages\CreateTargetProduksi;
use App\Filament\Resources\TargetProduksis\Pages\EditTargetProduksi;
use App\Filament\Resources\TargetProduksis\Pages\ListTargetProduksis;
use App\Filament\Resources\TargetProduksis\Pages\ViewTargetProduksi;
use App\Filament\Resources\TargetProduksis\Schemas\TargetProduksiForm;
use App\Filament\Resources\TargetProduksis\Tables\TargetProduksisTable;
use App\Models\TargetProduksi;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class TargetProduksiResource extends Resource
{
    protected static ?string $model = TargetProduksi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    // Sama grup dengan modul Produksi lain (Produksi Harian/Kiriman Vendor/Bahan Baku/
    // Pemakaian Bahan Harian), sesuai instruksi.
    protected static string|UnitEnum|null $navigationGroup = 'Produksi & Pengiriman';

    protected static ?string $modelLabel = 'Target Produksi';

    protected static ?string $pluralModelLabel = 'Target Produksi';

    public static function form(Schema $schema): Schema
    {
        return TargetProduksiForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TargetProduksisTable::configure($table);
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
            'index' => ListTargetProduksis::route('/'),
            'create' => CreateTargetProduksi::route('/create'),
            'view' => ViewTargetProduksi::route('/{record}'),
            'edit' => EditTargetProduksi::route('/{record}/edit'),
        ];
    }
}
