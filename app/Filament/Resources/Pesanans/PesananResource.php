<?php

namespace App\Filament\Resources\Pesanans;

use App\Filament\Resources\Pesanans\Pages\CreatePesanan;
use App\Filament\Resources\Pesanans\Pages\EditPesanan;
use App\Filament\Resources\Pesanans\Pages\ListPesanans;
use App\Filament\Resources\Pesanans\Pages\ViewPesanan;
use App\Filament\Resources\Pesanans\Schemas\PesananForm;
use App\Filament\Resources\Pesanans\Tables\PesanansTable;
use App\Models\Pesanan;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Merekam PO/permintaan resmi dari brand (nomor PO brand + lampiran dokumen + item yang
 * dipesan) -- sebelumnya modelnya (Pesanan/PesananDetail) sudah ada & terhubung ke
 * ProduksiHarian/ProduksiEksternal/TargetProduksi/Pengiriman (opsional, "tandai ke pesanan
 * ini"), tapi TIDAK PERNAH punya Resource sendiri, jadi tidak ada cara membuat Pesanan sama
 * sekali lewat panel sebelum Resource ini dibuat.
 */
class PesananResource extends Resource
{
    protected static ?string $model = Pesanan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    // Grup sama dengan modul Produksi/Pengiriman lain -- Pesanan secara alami mendahului
    // Target Produksi/Produksi Harian/Pengiriman dalam alur kerja (PO dulu, baru produksi &
    // kirim), jadi masuk grup yang sama, bukan grup terpisah.
    protected static string|UnitEnum|null $navigationGroup = 'Produksi & Pengiriman';

    protected static ?string $modelLabel = 'Pesanan';

    protected static ?string $pluralModelLabel = 'Pesanan';

    public static function form(Schema $schema): Schema
    {
        return PesananForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PesanansTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPesanans::route('/'),
            'create' => CreatePesanan::route('/create'),
            'view' => ViewPesanan::route('/{record}'),
            'edit' => EditPesanan::route('/{record}/edit'),
        ];
    }
}
