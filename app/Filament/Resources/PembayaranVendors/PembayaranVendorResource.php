<?php

namespace App\Filament\Resources\PembayaranVendors;

use App\Filament\Resources\PembayaranVendors\Pages\ListPembayaranVendors;
use App\Filament\Resources\PembayaranVendors\Pages\ViewPembayaranVendor;
use App\Filament\Resources\PembayaranVendors\Schemas\PembayaranVendorInfolist;
use App\Filament\Resources\PembayaranVendors\Tables\PembayaranVendorsTable;
use App\Models\PembayaranVendor;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Resource mandiri (bukan cuma RelationManager) -- tujuannya laporan arus kas KELUAR ke
 * vendor lintas invoice sekaligus, READ-ONLY (list + view), pola identik PembayaranResource
 * (brand). SENGAJA TIDAK ADA halaman Create/Edit -- pembayaran cuma boleh dibuat lewat tab
 * "Riwayat Pembayaran" di halaman detail Invoice Vendor (lihat
 * App\Filament\Resources\InvoiceVendors\RelationManagers\PembayaranVendorRelationManager),
 * supaya tidak ada 2 pintu masuk paralel yang bisa saling tidak konsisten.
 *
 * shouldRegisterNavigation() => false -- Resource ini SENGAJA tidak muncul sebagai menu
 * sidebar sendiri (cukup satu menu "Pembayaran" di sidebar, bukan dua terpisah brand/vendor)
 * -- TAPI class/route/halaman-nya TETAP ada & berfungsi penuh, cuma disembunyikan dari
 * navigasi. Akses tetap lewat PembayaranVendorRelationManager di halaman View InvoiceVendor
 * (yang menampilkan tabel ini persis, cuma discoped ke satu invoice). Tidak ada link/
 * referensi lain ke route Resource ini di manapun di codebase (sudah dicek: grep
 * "PembayaranVendorResource" cuma muncul di file-file milik Resource ini sendiri), jadi
 * menyembunyikannya dari navigasi tidak meninggalkan broken link di tempat lain.
 */
class PembayaranVendorResource extends Resource
{
    protected static ?string $model = PembayaranVendor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Tagihan & Pembayaran';

    protected static ?string $navigationLabel = 'Pembayaran Vendor';

    protected static ?string $modelLabel = 'Pembayaran Vendor';

    protected static ?string $pluralModelLabel = 'Pembayaran Vendor';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return PembayaranVendorInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PembayaranVendorsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPembayaranVendors::route('/'),
            'view' => ViewPembayaranVendor::route('/{record}'),
        ];
    }
}
