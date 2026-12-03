<?php

namespace App\Filament\Resources\SablonHarians\Tables;

use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SablonHariansTable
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
                TextColumn::make('pegawai.nama')
                    ->label('Pegawai')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('artikelVariant.nama_lengkap')
                    ->label('Artikel / Varian')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('artikelVariant', function (Builder $q) use ($search) {
                            $q->whereHas('artikel', fn (Builder $q2) => $q2->where('nama_artikel', 'like', "%{$search}%"))
                                ->orWhereHas('warna', fn (Builder $q2) => $q2->where('nama_warna', 'like', "%{$search}%"))
                                ->orWhereHas('ukuran', fn (Builder $q2) => $q2->where('nama_ukuran', 'like', "%{$search}%"));
                        });
                    })
                    ->sortable(),
                TextColumn::make('jumlah_pcs')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable(),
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
