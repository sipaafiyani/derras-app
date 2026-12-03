<?php

namespace App\Filament\Resources\CuttingHarians\Tables;

use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CuttingHariansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // withSum (bukan panggil accessor getTotalPcsAttribute() per baris) -- hindari
            // N+1 query di tabel list, pola sama seperti scopeWithSisaStok() di ArtikelVariant.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withSum('details as total_pcs_query', 'jumlah_pcs'))
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('tanggal')
                    ->date()
                    ->sortable(),
                TextColumn::make('pesanan.label_ringkas')
                    ->label('Pesanan (PO)')
                    ->searchable(),
                TextColumn::make('pegawai.nama')
                    ->label('Pegawai')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('total_pcs_query')
                    ->label('Total Pcs')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd(),
                TextColumn::make('subtotal')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('pegawai_id')
                    ->label('Pegawai')
                    ->relationship('pegawai', 'nama')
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
