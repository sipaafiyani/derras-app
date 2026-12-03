<?php

namespace App\Filament\Resources\Pengirimen;

use App\Filament\Resources\Pengirimen\Pages\CreatePengiriman;
use App\Filament\Resources\Pengirimen\Pages\EditPengiriman;
use App\Filament\Resources\Pengirimen\Pages\ListPengirimen;
use App\Filament\Resources\Pengirimen\Schemas\PengirimanForm;
use App\Filament\Resources\Pengirimen\Tables\PengirimenTable;
use App\Models\Pengiriman;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class PengirimanResource extends Resource
{
    protected static ?string $model = Pengiriman::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Produksi & Pengiriman';

    // Laravel's Str::plural() salah mengira "Pengiriman" berakhiran "-man" (seperti "man" -> "men"
    // dalam bahasa Inggris), sehingga slug/namespace auto-generate jadi "pengirimen"/"Pengirimen".
    // Slug URL dikunci manual di sini supaya tetap "pengirimans" sesuai konvensi resource lain.
    // $modelLabel/$pluralModelLabel di bawah juga sekalian menghindari salah-tebak yang sama
    // untuk label yang tampil di UI (sidebar, judul halaman, breadcrumb).
    protected static ?string $slug = 'pengirimans';

    protected static ?string $modelLabel = 'Pengiriman Brand';

    protected static ?string $pluralModelLabel = 'Pengiriman Brand';

    public static function form(Schema $schema): Schema
    {
        return PengirimanForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PengirimenTable::configure($table);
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
            'index' => ListPengirimen::route('/'),
            'create' => CreatePengiriman::route('/create'),
            'edit' => EditPengiriman::route('/{record}/edit'),
        ];
    }
}
