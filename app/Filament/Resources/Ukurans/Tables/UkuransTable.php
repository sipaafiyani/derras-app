<?php

namespace App\Filament\Resources\Ukurans\Tables;

use App\Models\Ukuran;
use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class UkuransTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('nama_ukuran')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('urutan')
                    ->placeholder('- (otomatis di akhir)')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable(),
                // withCount() dipakai (bukan panggil relasi per baris) supaya tidak N+1 --
                // info ini membantu admin cek dulu sebelum coba hapus ukuran yang masih dipakai.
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
            // Urutan tampil default di halaman List -- ->defaultSort() cuma ->orderBy()
            // biasa (urutan NULL ikut aturan default MySQL, tampil PALING AWAL di ASC),
            // beda dari Ukuran::scopeUrut() yang dipakai di tempat lain (BAGIAN 2, taruh
            // NULL di akhir) -- tapi berhubung ke-5 ukuran standar saat ini semua sudah
            // diisi urutan, hasilnya sama saja untuk data yang ada sekarang. Sengaja pakai
            // ->defaultSort() polos di sini sesuai spesifikasi (halaman manajemen data
            // master ini beda tujuan dari tempat-tempat PEMAKAIAN Ukuran).
            ->defaultSort('urutan')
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
                            /** @var Collection<int, Ukuran> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (Ukuran $ukuran): bool => $ukuran->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian ukuran tidak bisa dihapus')
                                    ->body(
                                        'Ukuran berikut masih dipakai oleh varian artikel: '
                                        . $bermasalah->pluck('nama_ukuran')->implode(', ')
                                        . '. Batalkan pilihan ukuran tersebut lalu coba lagi.'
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
