<?php

namespace App\Filament\Resources\PenyesuaianStoks;

use App\Filament\Resources\PenyesuaianStoks\Pages\CreatePenyesuaianStok;
use App\Filament\Resources\PenyesuaianStoks\Pages\EditPenyesuaianStok;
use App\Filament\Resources\PenyesuaianStoks\Pages\ListPenyesuaianStoks;
use App\Filament\Resources\PenyesuaianStoks\Schemas\PenyesuaianStokForm;
use App\Filament\Resources\PenyesuaianStoks\Tables\PenyesuaianStoksTable;
use App\Models\PenyesuaianStok;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class PenyesuaianStokResource extends Resource
{
    protected static ?string $model = PenyesuaianStok::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Produksi & Pengiriman';

    protected static ?string $modelLabel = 'Penyesuaian Stok';

    protected static ?string $pluralModelLabel = 'Penyesuaian Stok';

    protected static ?int $navigationSort = 60;

    public static function form(Schema $schema): Schema
    {
        return PenyesuaianStokForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PenyesuaianStoksTable::configure($table);
    }

    /**
     * Baris yang di-generate stok opname (stok_opname_detail_id terisi) TIDAK boleh
     * diedit/dihapus dari sini -- satu-satunya cara mengubahnya adalah "Batalkan Opname".
     */
    public static function canEdit(Model $record): bool
    {
        return $record->stok_opname_detail_id === null;
    }

    public static function canDelete(Model $record): bool
    {
        return $record->stok_opname_detail_id === null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPenyesuaianStoks::route('/'),
            'create' => CreatePenyesuaianStok::route('/create'),
            'edit' => EditPenyesuaianStok::route('/{record}/edit'),
        ];
    }
}
