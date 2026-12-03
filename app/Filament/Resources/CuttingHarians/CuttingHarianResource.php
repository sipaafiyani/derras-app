<?php

namespace App\Filament\Resources\CuttingHarians;

use App\Filament\Resources\CuttingHarians\Pages\CreateCuttingHarian;
use App\Filament\Resources\CuttingHarians\Pages\EditCuttingHarian;
use App\Filament\Resources\CuttingHarians\Pages\ListCuttingHarians;
use App\Filament\Resources\CuttingHarians\RelationManagers\BahansRelationManager;
use App\Filament\Resources\CuttingHarians\RelationManagers\DetailsRelationManager;
use App\Filament\Resources\CuttingHarians\Schemas\CuttingHarianForm;
use App\Filament\Resources\CuttingHarians\Tables\CuttingHariansTable;
use App\Models\CuttingHarian;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Grup navigasi "Produksi Potongan" BARU (terpisah dari "Produksi & Pengiriman" yang sudah
 * ada) -- modul Cutting & Sablon sengaja dipisah dari alur Produksi Harian/Pengiriman yang
 * sudah berjalan aktif setiap hari, supaya rollout bertahap tidak mengganggu operasional
 * yang sudah ada (lihat catatan proyek "Modul Cutting & Sablon").
 */
class CuttingHarianResource extends Resource
{
    protected static ?string $model = CuttingHarian::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScissors;

    protected static string|UnitEnum|null $navigationGroup = 'Produksi Potongan';

    protected static ?string $modelLabel = 'Cutting Harian';

    protected static ?string $pluralModelLabel = 'Cutting Harian';

    public static function form(Schema $schema): Schema
    {
        return CuttingHarianForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CuttingHariansTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            BahansRelationManager::class,
            DetailsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCuttingHarians::route('/'),
            'create' => CreateCuttingHarian::route('/create'),
            'edit' => EditCuttingHarian::route('/{record}/edit'),
        ];
    }
}
