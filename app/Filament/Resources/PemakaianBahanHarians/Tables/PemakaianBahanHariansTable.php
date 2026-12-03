<?php

namespace App\Filament\Resources\PemakaianBahanHarians\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Support\Angka;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PemakaianBahanHariansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('tanggal')
                    ->date()
                    ->sortable(),
                TextColumn::make('artikel.nama_artikel')
                    ->label('Artikel')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('bahan.nama_bahan')
                    ->label('Bahan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('jumlah_pakai')
                    ->label('Jumlah Terpakai')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state, 4))
                    ->alignEnd()
                    ->sortable()
                    ->suffix(fn ($record): string => ' ' . $record->bahan->satuan),
                TextColumn::make('catatan')
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('tanggal', 'desc')
            ->filters([
                SelectFilter::make('artikel_id')
                    ->label('Artikel')
                    ->relationship('artikel', 'nama_artikel')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('bahan_id')
                    ->label('Bahan')
                    ->relationship('bahan', 'nama_bahan')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
