<?php

namespace App\Filament\Resources\Pegawais\Tables;

use App\Models\Pegawai;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class PegawaisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('kode_pegawai')
                    ->label('Kode Pegawai')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('nama')
                    ->searchable(),
                TextColumn::make('no_hp')
                    ->searchable(),
                TextColumn::make('status')
                    ->searchable(),
                TextColumn::make('role_kerja')
                    ->label('Role Kerja')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'cutting' => 'Cutting',
                        'sablon' => 'Sablon',
                        default => 'Jahit',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'cutting' => 'warning',
                        'sablon' => 'info',
                        default => 'success',
                    })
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
                SelectFilter::make('role_kerja')
                    ->label('Role Kerja')
                    ->options([
                        'jahit' => 'Jahit',
                        'cutting' => 'Cutting',
                        'sablon' => 'Sablon',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            /** @var Collection<int, Pegawai> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (Pegawai $pegawai): bool => $pegawai->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian pegawai tidak bisa dihapus')
                                    ->body(
                                        'Pegawai berikut masih punya data terkait: '
                                        . $bermasalah->pluck('nama')->implode(', ')
                                        . '. Batalkan pilihan pegawai tersebut lalu coba lagi.'
                                    )
                                    ->danger()
                                    ->send();

                                $action->halt();
                            }
                        }),
                ]),
            ]);
    }
}
