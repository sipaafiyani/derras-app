<?php

namespace App\Filament\Resources\Bahans\Tables;

use App\Models\Bahan;
use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class BahansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('nama_bahan')
                    ->searchable(),
                TextColumn::make('satuan')
                    ->searchable(),
                // sisa_stok/status_stok sengaja tidak ->sortable() -- keduanya accessor
                // turunan (dihitung dari SUM pembelian - pemakaian), bukan kolom asli, jadi
                // butuh subquery agregat (pola withSum() seperti di StokArtikel) kalau mau
                // sortable. Belum dibutuhkan untuk daftar bahan yang jumlahnya wajar; bisa
                // ditambahkan nanti kalau memang perlu.
                TextColumn::make('sisa_stok')
                    ->label('Sisa Stok')
                    ->state(fn (Bahan $record): float => $record->sisa_stok)
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state, 4))
                    ->alignEnd(),
                TextColumn::make('stok_minimum')
                    ->label('Stok Minimum')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state, 4))
                    ->alignEnd()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status_stok')
                    ->label('Status Stok')
                    ->state(fn (Bahan $record): string => $record->stok_menipis ? 'Menipis' : 'Aman')
                    ->badge()
                    ->color(fn (Bahan $record): string => $record->stok_menipis ? 'danger' : 'success'),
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
                            /** @var Collection<int, Bahan> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (Bahan $bahan): bool => $bahan->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian bahan tidak bisa dihapus')
                                    ->body(
                                        'Bahan berikut masih punya data terkait: '
                                        . $bermasalah->pluck('nama_bahan')->implode(', ')
                                        . '. Batalkan pilihan bahan tersebut lalu coba lagi.'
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
