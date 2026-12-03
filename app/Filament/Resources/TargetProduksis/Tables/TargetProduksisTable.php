<?php

namespace App\Filament\Resources\TargetProduksis\Tables;

use App\Models\ArtikelVariant;
use App\Models\TargetProduksi;
use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class TargetProduksisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('artikelVariant.nama_lengkap')
                    ->label('Artikel')
                    // Lihat catatan lengkap kenapa pakai query custom (bukan
                    // searchable(['warna','ukuran'])) di ProduksiHariansTable.
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('artikelVariant', function (Builder $q) use ($search) {
                            $q->whereHas('artikel', fn (Builder $q2) => $q2->where('nama_artikel', 'like', "%{$search}%"))
                                ->orWhereHas('warna', fn (Builder $q2) => $q2->where('nama_warna', 'like', "%{$search}%"))
                                ->orWhereHas('ukuran', fn (Builder $q2) => $q2->where('nama_ukuran', 'like', "%{$search}%"));
                        });
                    })
                    ->sortable(),
                TextColumn::make('jumlah_target')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable(),
                // jumlah_terpenuhi/sisa_target sengaja tidak ->sortable() -- accessor
                // turunan (SUM produksi harian + eksternal), bukan kolom asli.
                TextColumn::make('jumlah_terpenuhi')
                    ->state(fn (TargetProduksi $record): int => $record->jumlah_terpenuhi)
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd(),
                TextColumn::make('sisa_target')
                    ->state(fn (TargetProduksi $record): int => $record->sisa_target)
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'selesai' ? 'success' : 'warning'),
                TextColumn::make('sumber')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'otomatis_pesanan' => 'Otomatis dari Pesanan',
                        default => 'Manual',
                    }),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'aktif' => 'Aktif',
                        'selesai' => 'Selesai',
                    ]),
                SelectFilter::make('sumber')
                    ->options([
                        'manual' => 'Manual',
                        'otomatis_pesanan' => 'Otomatis dari Pesanan',
                    ]),
                SelectFilter::make('artikel_variant_id')
                    ->label('Artikel')
                    ->relationship('artikelVariant', 'id')
                    ->getOptionLabelFromRecordUsing(fn (ArtikelVariant $record): string => $record->nama_lengkap)
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            /** @var Collection<int, TargetProduksi> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (TargetProduksi $target): bool => $target->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian target produksi tidak bisa dihapus')
                                    ->body(
                                        'Target berikut masih punya data terkait: '
                                        . $bermasalah->map(fn (TargetProduksi $t): string => $t->artikelVariant->nama_lengkap)->implode(', ')
                                        . '. Batalkan pilihan target tersebut lalu coba lagi.'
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
