<?php

namespace App\Filament\Resources\Pembayarans;

use App\Filament\Resources\Pembayarans\Pages\ListPembayarans;
use App\Filament\Resources\Pembayarans\Pages\ViewPembayaran;
use App\Filament\Resources\Pembayarans\Schemas\PembayaranInfolist;
use App\Filament\Resources\Pembayarans\Tables\PembayaransTable;
use App\Models\Pembayaran;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Resource mandiri (bukan cuma RelationManager) -- tujuannya laporan arus kas masuk lintas
 * brand & lintas tagihan sekaligus (lihat PembayaransTable filter brand/metode/rentang
 * tanggal), READ-ONLY (list + view). SENGAJA TIDAK ADA halaman Create/form() di sini lagi --
 * kebijakan baru: pembayaran cuma boleh dibuat lewat Tagihan Batch (lihat
 * App\Filament\Resources\TagihanBrandRecords\RelationManagers\PembayaranRelationManager),
 * supaya tidak ada 2 pintu masuk paralel yang bisa saling tidak konsisten. Baris Pembayaran
 * LAMA (dibuat sebelum kebijakan ini, lewat invoice_brand_id langsung) tetap tampil apa
 * adanya di sini, cuma tidak bisa dibuat ULANG lewat cara itu lagi.
 */
class PembayaranResource extends Resource
{
    protected static ?string $model = Pembayaran::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Tagihan & Pembayaran';

    protected static ?string $modelLabel = 'Pembayaran';

    protected static ?string $pluralModelLabel = 'Pembayaran';

    public static function infolist(Schema $schema): Schema
    {
        return PembayaranInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PembayaransTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPembayarans::route('/'),
            'view' => ViewPembayaran::route('/{record}'),
        ];
    }
}
