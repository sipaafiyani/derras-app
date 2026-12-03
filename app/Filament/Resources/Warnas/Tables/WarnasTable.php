<?php

namespace App\Filament\Resources\Warnas\Tables;

use App\Models\Warna;
use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class WarnasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('nama_warna')
                    ->searchable()
                    ->sortable(),
                // withCount() dipakai (bukan panggil relasi per baris) supaya tidak N+1 --
                // info ini membantu admin cek dulu sebelum coba hapus warna yang masih dipakai.
                TextColumn::make('artikel_variants_count')
                    ->label('Dipakai di Varian')
                    ->counts('artikelVariants')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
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
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            /** @var Collection<int, Warna> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (Warna $warna): bool => $warna->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian warna tidak bisa dihapus')
                                    ->body(
                                        'Warna berikut masih dipakai oleh varian artikel: '
                                        . $bermasalah->pluck('nama_warna')->implode(', ')
                                        . '. Batalkan pilihan warna tersebut lalu coba lagi.'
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
