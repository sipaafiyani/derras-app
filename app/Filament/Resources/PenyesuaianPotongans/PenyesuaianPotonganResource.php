<?php

namespace App\Filament\Resources\PenyesuaianPotongans;

use App\Filament\Resources\PenyesuaianPotongans\Pages\CreatePenyesuaianPotongan;
use App\Filament\Resources\PenyesuaianPotongans\Pages\EditPenyesuaianPotongan;
use App\Filament\Resources\PenyesuaianPotongans\Pages\ListPenyesuaianPotongans;
use App\Filament\Resources\PenyesuaianPotongans\Schemas\PenyesuaianPotonganForm;
use App\Filament\Resources\PenyesuaianPotongans\Tables\PenyesuaianPotongansTable;
use App\Models\PenyesuaianPotongan;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class PenyesuaianPotonganResource extends Resource
{
    protected static ?string $model = PenyesuaianPotongan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Produksi Potongan';

    protected static ?string $modelLabel = 'Penyesuaian Stok Potongan';

    protected static ?string $pluralModelLabel = 'Penyesuaian Stok Potongan';

    public static function form(Schema $schema): Schema
    {
        return PenyesuaianPotonganForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PenyesuaianPotongansTable::configure($table);
    }

    /**
     * Baris yang di-generate stok opname TIDAK boleh diedit/dihapus dari sini -- pola sama
     * PenyesuaianStokResource.
     */
    public static function canEdit(Model $record): bool
    {
        return $record->opname_potongan_detail_id === null;
    }

    public static function canDelete(Model $record): bool
    {
        return $record->opname_potongan_detail_id === null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPenyesuaianPotongans::route('/'),
            'create' => CreatePenyesuaianPotongan::route('/create'),
            'edit' => EditPenyesuaianPotongan::route('/{record}/edit'),
        ];
    }
}
