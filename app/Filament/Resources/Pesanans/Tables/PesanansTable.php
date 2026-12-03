<?php

namespace App\Filament\Resources\Pesanans\Tables;

use App\Models\Pesanan;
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

class PesanansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // withSum() supaya tidak N+1 -- 1 baris tabel = 1 Pesanan, dan
            // total_dipesan/jumlah_item masing-masing butuh query relasi sendiri kalau
            // dipanggil langsung. Pola sama dengan InvoiceBrandsTable.
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount('details as jumlah_item')
                ->withSum('details as total_dipesan_sum', 'jumlah_dipesan'))
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('nomor_po_brand')
                    ->label('Nomor PO Brand')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('brand.nama_brand')
                    ->label('Brand')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tanggal_pesan')
                    ->date()
                    ->sortable(),
                TextColumn::make('jumlah_item')
                    ->label('Jumlah Item')
                    ->alignEnd(),
                TextColumn::make('total_dipesan_sum')
                    ->label('Total Dipesan')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->suffix(' pcs')
                    ->alignEnd(),
                TextColumn::make('status_otomatis')
                    ->label('Status')
                    ->badge()
                    // Dipanggil langsung dari method model (bukan withSum()) -- gabungan
                    // dari SUM lewat 2 level relasi (details -> pengirimanDetails), bukan
                    // SUM kolom tunggal yang bisa diringkas withSum(). Pola sama dengan
                    // kolom 'status_pembayaran' di InvoiceBrandsTable.
                    ->state(fn (Pesanan $record): string => $record->getStatusOtomatis())
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'selesai' => 'Selesai',
                        'sebagian_terkirim' => 'Sebagian Terkirim',
                        default => 'Pending',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'selesai' => 'success',
                        'sebagian_terkirim' => 'warning',
                        default => 'gray',
                    }),
            ])
            // Terbaru di atas -- pola sama dengan InvoiceBrandsTable/PengirimenTable.
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('brand_id')
                    ->label('Brand')
                    ->relationship('brand', 'nama_brand')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status_otomatis')
                    ->label('Status')
                    ->options([
                        'pending' => 'Pending',
                        'sebagian_terkirim' => 'Sebagian Terkirim',
                        'selesai' => 'Selesai',
                    ])
                    // Status murni kalkulasi (bukan kolom asli) -- disaring lewat daftar ID
                    // yang cocok, pola sama dengan filter 'status' di InvoiceBrandsTable.
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! $value) {
                            return $query;
                        }

                        $idsCocok = Pesanan::query()
                            ->get()
                            ->filter(fn (Pesanan $pesanan): bool => $pesanan->getStatusOtomatis() === $value)
                            ->pluck('id');

                        return $query->whereIn('id', $idsCocok);
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            /** @var Collection<int, Pesanan> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (Pesanan $pesanan): bool => $pesanan->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian pesanan tidak bisa dihapus')
                                    ->body(
                                        'Pesanan berikut masih punya data terkait: '
                                        . $bermasalah->pluck('id')->map(fn ($id) => "#{$id}")->implode(', ')
                                        . '. Batalkan pilihan pesanan tersebut lalu coba lagi.'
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
