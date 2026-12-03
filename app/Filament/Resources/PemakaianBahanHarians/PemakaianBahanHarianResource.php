<?php

namespace App\Filament\Resources\PemakaianBahanHarians;

use App\Filament\Resources\PemakaianBahanHarians\Pages\CreatePemakaianBahanHarian;
use App\Filament\Resources\PemakaianBahanHarians\Pages\EditPemakaianBahanHarian;
use App\Filament\Resources\PemakaianBahanHarians\Pages\ListPemakaianBahanHarians;
use App\Filament\Resources\PemakaianBahanHarians\Schemas\PemakaianBahanHarianForm;
use App\Filament\Resources\PemakaianBahanHarians\Tables\PemakaianBahanHariansTable;
use App\Models\PemakaianBahanHarian;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class PemakaianBahanHarianResource extends Resource
{
    protected static ?string $model = PemakaianBahanHarian::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScissors;

    // Sama grup dengan Bahan dan modul Produksi, sesuai instruksi.
    protected static string|UnitEnum|null $navigationGroup = 'Produksi & Pengiriman';

    protected static ?string $modelLabel = 'Pemakaian Bahan Harian';

    protected static ?string $pluralModelLabel = 'Pemakaian Bahan Harian';

    public static function form(Schema $schema): Schema
    {
        return PemakaianBahanHarianForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PemakaianBahanHariansTable::configure($table);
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
            'index' => ListPemakaianBahanHarians::route('/'),
            'create' => CreatePemakaianBahanHarian::route('/create'),
            'edit' => EditPemakaianBahanHarian::route('/{record}/edit'),
        ];
    }
}
