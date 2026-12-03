<?php

namespace App\Filament\Resources\CuttingHarians\RelationManagers;

use App\Support\Angka;
use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;

/**
 * Inline-edit jumlah_roll per bahan untuk sesi cutting ini -- pola sama persis dengan
 * App\Filament\Resources\StokOpnames\RelationManagers\DetailsRelationManager (TextInputColumn,
 * bukan form modal).
 */
class BahansRelationManager extends RelationManager
{
    protected static string $relationship = 'bahans';

    protected static ?string $title = 'Bahan Dipotong';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn ($query) => $query->with('bahan'))
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('bahan.nama_bahan')
                    ->label('Bahan'),
                TextInputColumn::make('jumlah_roll')
                    ->label('Jumlah Roll Dipakai')
                    ->type('number')
                    ->rules(['required', 'integer', 'min:0']),
                TextColumn::make('bahan.sisa_stok')
                    ->label('Sisa Stok Bahan Saat Ini')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd(),
            ])
            ->recordActions([
                DeleteAction::make(),
            ]);
    }
}
