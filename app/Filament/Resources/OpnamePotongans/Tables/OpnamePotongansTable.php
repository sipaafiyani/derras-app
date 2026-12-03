<?php

namespace App\Filament\Resources\OpnamePotongans\Tables;

use App\Models\OpnamePotongan;
use App\Models\PenyesuaianPotongan;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class OpnamePotongansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal', 'desc')
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('nomor')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('jenis_stok')
                    ->label('Jenis Stok')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PenyesuaianPotongan::JENIS_STOK[$state] ?? $state)
                    ->color(fn (string $state): string => $state === 'hasil_sablon' ? 'success' : 'info')
                    ->sortable(),
                TextColumn::make('tanggal')
                    ->date()
                    ->sortable(),
                TextColumn::make('brand.nama_brand')
                    ->label('Brand')
                    ->placeholder('Semua brand')
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => $state === 'selesai' ? 'success' : 'warning')
                    ->sortable(),
                TextColumn::make('details_count')
                    ->label('Baris')
                    ->counts('details')
                    ->alignEnd(),
                TextColumn::make('dihitung')
                    ->label('Sudah Dihitung')
                    ->state(fn (OpnamePotongan $record): string => $record->details()->whereNotNull('stok_fisik')->count() . ' / ' . $record->details()->count())
                    ->alignEnd(),
                TextColumn::make('selesai_at')
                    ->label('Difinalisasi')
                    ->dateTime()
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('user.name')
                    ->label('Oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('jenis_stok')
                    ->label('Jenis Stok')
                    ->options(PenyesuaianPotongan::JENIS_STOK),
                SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'selesai' => 'Selesai',
                    ]),
                SelectFilter::make('brand_id')
                    ->label('Brand')
                    ->relationship('brand', 'nama_brand')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            $bermasalah = $records->filter(fn (OpnamePotongan $o): bool => $o->alasanTidakBisaDihapus() !== null);

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian opname tidak bisa dihapus')
                                    ->body('Opname berikut masih berstatus selesai: ' . $bermasalah->pluck('nomor')->implode(', ')
                                        . '. Batalkan dulu lewat halaman edit-nya.')
                                    ->danger()
                                    ->send();

                                $action->halt();
                            }
                        }),
                ]),
            ]);
    }
}
