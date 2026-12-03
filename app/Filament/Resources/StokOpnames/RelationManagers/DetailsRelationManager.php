<?php

namespace App\Filament\Resources\StokOpnames\RelationManagers;

use App\Models\StokOpname;
use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\DeleteAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DetailsRelationManager extends RelationManager
{
    protected static string $relationship = 'details';

    protected static ?string $title = 'Detail Hitung Fisik';

    protected function sudahSelesai(): bool
    {
        /** @var StokOpname $owner */
        $owner = $this->getOwnerRecord();

        return $owner->sudah_selesai;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->defaultSort('id')
            // Eager load artikel (bukan cuma artikelVariant) -- kolom harga_satuan/nilai_fisik
            // baru di bawah menembus relasi artikelVariant->artikel, tanpa ini jadi N+1.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('artikelVariant.artikel'))
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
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
                TextColumn::make('stok_sistem')
                    ->label('Stok Sistem')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable(),
                TextInputColumn::make('stok_fisik')
                    ->label('Stok Fisik')
                    ->type('number')
                    ->rules(['nullable', 'integer', 'min:0'])
                    ->disabled(fn (): bool => $this->sudahSelesai()),
                TextColumn::make('selisih_tampil')
                    ->label('Selisih')
                    ->state(fn ($record): ?int => $this->sudahSelesai() ? $record->selisih : $record->selisih_sementara)
                    ->badge()
                    ->formatStateUsing(fn (?int $state): string => $state === null ? 'belum dihitung' : ($state > 0 ? '+' . $state : (string) $state))
                    ->color(fn (?int $state): string => match (true) {
                        $state === null => 'gray',
                        $state === 0 => 'success',
                        $state > 0 => 'info',
                        default => 'danger',
                    }),
                TextColumn::make('harga_satuan')
                    ->label('Harga/pcs')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('nilai_fisik')
                    ->label('Nilai (Stok Fisik)')
                    ->formatStateUsing(fn (?float $state): ?string => $state === null ? null : Angka::rupiah($state))
                    ->placeholder('-')
                    ->alignEnd()
                    ->weight('bold'),
                TextInputColumn::make('catatan')
                    ->label('Catatan')
                    ->disabled(fn (): bool => $this->sudahSelesai()),
            ])
            ->filters([
                SelectFilter::make('status_hitung')
                    ->label('Status Hitung')
                    ->options([
                        'sudah' => 'Sudah dihitung',
                        'belum' => 'Belum dihitung',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['value'] === 'sudah', fn (Builder $q) => $q->whereNotNull('stok_fisik'))
                        ->when($data['value'] === 'belum', fn (Builder $q) => $q->whereNull('stok_fisik'))),
                Filter::make('hanya_selisih')
                    ->label('Hanya yang selisih')
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('stok_fisik')
                        ->whereColumn('stok_fisik', '!=', 'stok_sistem')),
            ])
            ->headerActions([
                //
            ])
            ->recordActions([
                DeleteAction::make()
                    ->visible(fn (): bool => ! $this->sudahSelesai()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->visible(fn (): bool => ! $this->sudahSelesai()),
                ]),
            ]);
    }
}
