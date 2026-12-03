<?php

namespace App\Filament\Resources\CuttingHarians\RelationManagers;

use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;

/**
 * Inline-edit jumlah_pcs per ukuran (ArtikelVariant) untuk sesi cutting ini -- sumber "Stok
 * Hasil Cutting". Pola sama seperti BahansRelationManager/StokOpnames::DetailsRelationManager.
 */
class DetailsRelationManager extends RelationManager
{
    protected static string $relationship = 'details';

    protected static ?string $title = 'Hasil Potongan';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn ($query) => $query->with('artikelVariant.ukuran'))
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('artikelVariant.nama_lengkap')
                    ->label('Artikel / Varian'),
                TextInputColumn::make('jumlah_pcs')
                    ->label('Jumlah Dipotong')
                    ->type('number')
                    ->rules(['required', 'integer', 'min:0']),
            ])
            ->recordActions([
                DeleteAction::make(),
            ]);
    }
}
