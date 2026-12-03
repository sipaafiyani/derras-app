<?php

namespace App\Filament\Resources\Artikels\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Forms\Components\AngkaInput;
use App\Support\Angka;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class ArtikelBahansRelationManager extends RelationManager
{
    protected static string $relationship = 'artikelBahans';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('bahan_id')
                    ->relationship('bahan', 'nama_bahan')
                    ->searchable()
                    ->preload()
                    ->required()
                    // Validasi form ini (bukan cuma unique(artikel_id, bahan_id) di DB)
                    // supaya user dapat pesan error yang jelas sebelum submit kalau bahan
                    // yang sama sudah terdaftar untuk artikel ini, bukan error SQL mentah.
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('artikel_id', $this->getOwnerRecord()->id),
                    ),
                AngkaInput::make('perkiraan_pemakaian_per_pcs', desimalMaks: 4)
                    ->label('Perkiraan Pemakaian / pcs')
                    ->nullable()
                    ->helperText('Boleh pecahan, mis. 1,5 meter per pcs. Kosongkan kalau belum ada perkiraan.'),
                TextInput::make('catatan_perkiraan')
                    ->nullable(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('bahan_id')
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('bahan.nama_bahan')
                    ->label('Bahan')
                    ->searchable(),
                TextColumn::make('bahan.satuan')
                    ->label('Satuan'),
                TextColumn::make('perkiraan_pemakaian_per_pcs')
                    ->label('Perkiraan / pcs')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state, 4))
                    ->alignEnd()
                    ->placeholder('Belum ada perkiraan'),
                TextColumn::make('catatan_perkiraan')
                    ->label('Catatan')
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
