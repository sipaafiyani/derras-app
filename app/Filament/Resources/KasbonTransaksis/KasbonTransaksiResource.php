<?php

namespace App\Filament\Resources\KasbonTransaksis;

use App\Filament\Resources\KasbonTransaksis\Pages\CreateKasbonTransaksi;
use App\Filament\Resources\KasbonTransaksis\Pages\EditKasbonTransaksi;
use App\Filament\Resources\KasbonTransaksis\Pages\ListKasbonTransaksis;
use App\Filament\Resources\KasbonTransaksis\Schemas\KasbonTransaksiForm;
use App\Filament\Resources\KasbonTransaksis\Tables\KasbonTransaksisTable;
use App\Models\KasbonTransaksi;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Kartu Kasbon per pegawai harian -- lihat dokblok lengkap App\Models\KasbonTransaksi.
 */
class KasbonTransaksiResource extends Resource
{
    protected static ?string $model = KasbonTransaksi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Pegawai Harian';

    protected static ?string $navigationLabel = 'Kasbon';

    protected static ?string $modelLabel = 'Transaksi Kasbon';

    protected static ?string $pluralModelLabel = 'Kasbon';

    public static function form(Schema $schema): Schema
    {
        return KasbonTransaksiForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return KasbonTransaksisTable::configure($table);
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
            'index' => ListKasbonTransaksis::route('/'),
            'create' => CreateKasbonTransaksi::route('/create'),
            'edit' => EditKasbonTransaksi::route('/{record}/edit'),
        ];
    }
}
