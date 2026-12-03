<?php

namespace App\Filament\Resources\TagihanBrandRecords;

use App\Filament\Resources\TagihanBrandRecords\Pages\CreateTagihanBrandRecord;
use App\Filament\Resources\TagihanBrandRecords\Pages\EditTagihanBrandRecord;
use App\Filament\Resources\TagihanBrandRecords\Pages\ListTagihanBrandRecords;
use App\Filament\Resources\TagihanBrandRecords\Pages\ViewTagihanBrandRecord;
use App\Filament\Resources\TagihanBrandRecords\RelationManagers\PembayaranRelationManager;
use App\Filament\Resources\TagihanBrandRecords\Schemas\TagihanBrandRecordForm;
use App\Filament\Resources\TagihanBrandRecords\Schemas\TagihanBrandRecordInfolist;
use App\Filament\Resources\TagihanBrandRecords\Tables\TagihanBrandRecordsTable;
use App\Models\TagihanBrandRecord;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Resource utk baris "batch invoice" BARU di tabel tagihan_brands (lihat dokblok lengkap
 * App\Models\TagihanBrandRecord) -- mengumpulkan beberapa InvoiceBrand jadi satu tagihan
 * gabungan, dengan pembayaran (Mode Nominal / Mode Per Item per-invoice) yang mengacu
 * langsung ke batch ini, bukan ke satu InvoiceBrand tunggal.
 *
 * SENGAJA terpisah total dari App\Filament\Pages\TagihanBrand (laporan REKAP tagihan brand
 * per periode, baris LAMA di tabel yang sama) -- getEloquentQuery() di bawah memastikan
 * Resource ini cuma pernah melihat/mengubah baris BARU (tanggal_buat terisi), baris LAMA
 * tidak akan pernah muncul di sini sama sekali.
 */
class TagihanBrandRecordResource extends Resource
{
    protected static ?string $model = TagihanBrandRecord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentDuplicate;

    // Grup navigasi yang sama dengan InvoiceBrandResource/PembayaranResource -- satu sistem
    // "invoicing per-item + pembayaran parsial" yang sama, cuma level batch di atasnya.
    protected static string|UnitEnum|null $navigationGroup = 'Tagihan & Pembayaran';

    protected static ?string $navigationLabel = 'Tagihan Batch';

    protected static ?string $modelLabel = 'Tagihan Batch';

    protected static ?string $pluralModelLabel = 'Tagihan Batch';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->batch();
    }

    public static function form(Schema $schema): Schema
    {
        return TagihanBrandRecordForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return TagihanBrandRecordInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TagihanBrandRecordsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            PembayaranRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTagihanBrandRecords::route('/'),
            'create' => CreateTagihanBrandRecord::route('/create'),
            'view' => ViewTagihanBrandRecord::route('/{record}'),
            'edit' => EditTagihanBrandRecord::route('/{record}/edit'),
        ];
    }
}
