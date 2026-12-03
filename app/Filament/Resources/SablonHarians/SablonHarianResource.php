<?php

namespace App\Filament\Resources\SablonHarians;

use App\Filament\Resources\SablonHarians\Pages\CreateSablonHarian;
use App\Filament\Resources\SablonHarians\Pages\EditSablonHarian;
use App\Filament\Resources\SablonHarians\Pages\ListSablonHarians;
use App\Filament\Resources\SablonHarians\Schemas\SablonHarianForm;
use App\Filament\Resources\SablonHarians\Tables\SablonHariansTable;
use App\Models\SablonHarian;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class SablonHarianResource extends Resource
{
    protected static ?string $model = SablonHarian::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    // Grup sama dengan CuttingHarianResource -- lihat dokblok di sana.
    protected static string|UnitEnum|null $navigationGroup = 'Produksi Potongan';

    protected static ?string $modelLabel = 'Sablon Harian';

    protected static ?string $pluralModelLabel = 'Sablon Harian';

    public static function form(Schema $schema): Schema
    {
        return SablonHarianForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SablonHariansTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSablonHarians::route('/'),
            'create' => CreateSablonHarian::route('/create'),
            'edit' => EditSablonHarian::route('/{record}/edit'),
        ];
    }
}
