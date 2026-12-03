<?php

namespace App\Filament\Resources\Bahans\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Forms\Components\AngkaInput;
use App\Support\Angka;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PembelianBahansRelationManager extends RelationManager
{
    protected static string $relationship = 'pembelianBahans';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('tanggal_beli')
                    ->default(now())
                    ->required(),
                AngkaInput::make('jumlah', desimalMaks: 4)
                    ->label('Jumlah Beli')
                    ->required(),
                AngkaInput::rupiah('harga_per_satuan')
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('tanggal_beli')
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('tanggal_beli')
                    ->date()
                    ->sortable(),
                TextColumn::make('jumlah')
                    ->label('Jumlah Beli')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state, 4))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('harga_per_satuan')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd()
                    ->sortable(),
                // Readonly -- subtotal dihitung otomatis lewat model event
                // PembelianBahan::booted() (creating), bukan diinput manual.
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
                //
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
