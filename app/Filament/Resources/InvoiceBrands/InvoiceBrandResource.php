<?php

namespace App\Filament\Resources\InvoiceBrands;

use App\Filament\Resources\InvoiceBrands\Pages\CreateInvoiceBrand;
use App\Filament\Resources\InvoiceBrands\Pages\EditInvoiceBrand;
use App\Filament\Resources\InvoiceBrands\Pages\ListInvoiceBrands;
use App\Filament\Resources\InvoiceBrands\Pages\ViewInvoiceBrand;
use App\Filament\Resources\InvoiceBrands\RelationManagers\ReturRelationManager;
use App\Filament\Resources\InvoiceBrands\Schemas\InvoiceBrandForm;
use App\Filament\Resources\InvoiceBrands\Schemas\InvoiceBrandInfolist;
use App\Filament\Resources\InvoiceBrands\Tables\InvoiceBrandsTable;
use App\Models\InvoiceBrand;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class InvoiceBrandResource extends Resource
{
    protected static ?string $model = InvoiceBrand::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    // Grup navigasi baru khusus sistem tagihan multi-artikel + pembayaran parsial ini --
    // sengaja dipisah dari grup "Laporan" (tempat halaman TagihanBrand LAMA berada) supaya
    // dua sistem yang beda ini tidak campur aduk di sidebar yang sama.
    protected static string|UnitEnum|null $navigationGroup = 'Tagihan & Pembayaran';

    protected static ?string $modelLabel = 'Invoice Brand';

    protected static ?string $pluralModelLabel = 'Invoice Brand';

    public static function form(Schema $schema): Schema
    {
        return InvoiceBrandForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return InvoiceBrandInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InvoiceBrandsTable::configure($table);
    }

    /**
     * Sengaja tidak ada RelationManager Pembayaran lagi di sini -- tab "Riwayat Pembayaran"
     * yang dulu ada di halaman detail Invoice Brand ini DIHAPUS TAMPILANNYA (bukan datanya)
     * karena query-nya (InvoiceBrand::pembayarans(), filter invoice_brand_id) buta terhadap
     * pembayaran yang dicatat di level Tagihan Batch (tagihan_brand_id, invoice_brand_id
     * NULL) -- selalu tampil "No pembayarans" walau sebenarnya sudah ada pembayaran masuk
     * lewat batch, membingungkan. App\Filament\Resources\InvoiceBrands\RelationManagers\
     * PembayaranRelationManager TIDAK dihapus (filenya tetap ada, cuma tidak lagi
     * didaftarkan di sini) -- data pembayaran & model Pembayaran juga tidak disentuh sama
     * sekali. Kelola pembayaran lewat halaman Tagihan Batch (TagihanBrandRecordResource) atau
     * menu "Pembayaran" tersendiri di sidebar (PembayaranResource, read-only).
     *
     * ReturRelationManager (fitur Retur Barang) DITAMBAHKAN di sini -- penambahan murni,
     * tidak menghapus/mengubah apa pun yang sudah ada di atas.
     */
    public static function getRelations(): array
    {
        return [
            ReturRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoiceBrands::route('/'),
            'create' => CreateInvoiceBrand::route('/create'),
            'view' => ViewInvoiceBrand::route('/{record}'),
            'edit' => EditInvoiceBrand::route('/{record}/edit'),
        ];
    }
}
