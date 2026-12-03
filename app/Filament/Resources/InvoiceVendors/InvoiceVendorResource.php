<?php

namespace App\Filament\Resources\InvoiceVendors;

use App\Filament\Resources\InvoiceVendors\Pages\ListInvoiceVendors;
use App\Filament\Resources\InvoiceVendors\Pages\ViewInvoiceVendor;
use App\Filament\Resources\InvoiceVendors\RelationManagers\PembayaranVendorRelationManager;
use App\Filament\Resources\InvoiceVendors\Schemas\InvoiceVendorInfolist;
use App\Filament\Resources\InvoiceVendors\Tables\InvoiceVendorsTable;
use App\Models\InvoiceVendor;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * SENGAJA TIDAK ADA halaman Create/Edit -- InvoiceVendor cuma bisa dibuat lewat bulk action
 * "Buat Surat Jalan & Invoice" di ProduksiEksternalsTable (pilih beberapa kiriman vendor
 * yang sama, belum pernah ditagih), tidak ada form input manual terpisah. Resource ini
 * murni untuk MELIHAT (List + View) + kelola pembayaran (RelationManager) invoice yang
 * sudah terbentuk.
 */
class InvoiceVendorResource extends Resource
{
    protected static ?string $model = InvoiceVendor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Tagihan & Pembayaran';

    protected static ?string $navigationLabel = 'Invoice Vendor';

    protected static ?string $modelLabel = 'Invoice Vendor';

    protected static ?string $pluralModelLabel = 'Invoice Vendor';

    public static function infolist(Schema $schema): Schema
    {
        return InvoiceVendorInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InvoiceVendorsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [
            PembayaranVendorRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoiceVendors::route('/'),
            'view' => ViewInvoiceVendor::route('/{record}'),
        ];
    }
}
