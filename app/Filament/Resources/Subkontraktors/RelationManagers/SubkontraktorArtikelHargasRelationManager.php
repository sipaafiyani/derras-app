<?php

namespace App\Filament\Resources\Subkontraktors\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Forms\Components\AngkaInput;
use App\Support\Angka;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SubkontraktorArtikelHargasRelationManager extends RelationManager
{
    protected static string $relationship = 'artikelHarga';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('artikel_id')
                    ->relationship('artikel', 'nama_artikel')
                    ->searchable()
                    ->preload()
                    ->required(),
                AngkaInput::rupiah('harga_beli_per_pcs')
                    ->required(),
                DatePicker::make('berlaku_mulai')
                    ->default(now())
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nama_artikel')
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('artikel.nama_artikel')
                    ->label('Artikel')
                    ->searchable(),
                TextColumn::make('harga_beli_per_pcs')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('berlaku_mulai')
                    ->date()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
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
