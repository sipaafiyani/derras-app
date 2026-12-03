<?php

namespace App\Filament\Resources\HutangBahanBakus;

use App\Filament\Resources\HutangBahanBakus\Pages\CreateHutangBahanBaku;
use App\Filament\Resources\HutangBahanBakus\Pages\EditHutangBahanBaku;
use App\Filament\Resources\HutangBahanBakus\Pages\ListHutangBahanBakus;
use App\Filament\Resources\HutangBahanBakus\Schemas\HutangBahanBakuForm;
use App\Filament\Resources\HutangBahanBakus\Tables\HutangBahanBakusTable;
use App\Models\HutangBahanBakuTransaksi;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Kartu Hutang Bahan Baku -- hutang GLOBAL (bukan per vendor) untuk pembelian bahan baku
 * (kain), BERDIRI SENDIRI terpisah dari modul Bahan Baku (stok) yang sudah ada. Lihat
 * dokblok lengkap App\Models\HutangBahanBakuTransaksi.
 */
class HutangBahanBakuResource extends Resource
{
    protected static ?string $model = HutangBahanBakuTransaksi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Kartu Hutang Bahan Baku';

    protected static ?string $modelLabel = 'Transaksi Hutang Bahan Baku';

    protected static ?string $pluralModelLabel = 'Kartu Hutang Bahan Baku';

    public static function form(Schema $schema): Schema
    {
        return HutangBahanBakuForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return HutangBahanBakusTable::configure($table);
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
            'index' => ListHutangBahanBakus::route('/'),
            'create' => CreateHutangBahanBaku::route('/create'),
            'edit' => EditHutangBahanBaku::route('/{record}/edit'),
        ];
    }
}
