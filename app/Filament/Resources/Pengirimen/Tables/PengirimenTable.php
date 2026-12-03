<?php

namespace App\Filament\Resources\Pengirimen\Tables;

use App\Models\Pengiriman;
use App\Support\Angka;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class PengirimenTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('tanggal_kirim')
                    ->date()
                    ->sortable(),
                TextColumn::make('brand.nama_brand')
                    ->label('Brand')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('no_surat_jalan')
                    ->searchable(),
                TextColumn::make('total_nilai')
                    ->label('Total Nilai')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd(),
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
                SelectFilter::make('brand_id')
                    ->label('Brand')
                    ->relationship('brand', 'nama_brand')
                    ->searchable()
                    ->preload(),
                Filter::make('tanggal_kirim')
                    ->schema([
                        DatePicker::make('dari_tanggal')
                            ->label('Dari Tanggal'),
                        DatePicker::make('sampai_tanggal')
                            ->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['dari_tanggal'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('tanggal_kirim', '>=', $date),
                            )
                            ->when(
                                $data['sampai_tanggal'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('tanggal_kirim', '<=', $date),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['dari_tanggal'] ?? null) {
                            $indicators[] = 'Dari ' . Carbon::parse($data['dari_tanggal'])->translatedFormat('d M Y');
                        }

                        if ($data['sampai_tanggal'] ?? null) {
                            $indicators[] = 'Sampai ' . Carbon::parse($data['sampai_tanggal'])->translatedFormat('d M Y');
                        }

                        return $indicators;
                    }),
            ])
            // Terbaru di atas -- pola sama dengan InvoiceBrandsTable.
            ->defaultSort('id', 'desc')
            ->recordActions([
                // ->url() + ->openUrlInNewTab() (bukan ->action()) supaya Filament merender
                // anchor <a target="_blank"> sungguhan -- PDF buka di tab baru & bisa langsung
                // Ctrl+P. Pola sama dengan tombol "Cetak kwitansi" di PembayaransTable.
                Action::make('cetakSuratJalan')
                    ->label('Surat Jalan')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (Pengiriman $record): string => route('pengiriman.surat-jalan.cetak', $record))
                    ->openUrlInNewTab(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            /** @var Collection<int, Pengiriman> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (Pengiriman $pengiriman): bool => $pengiriman->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian pengiriman tidak bisa dihapus')
                                    ->body(
                                        'Pengiriman berikut masih punya invoice terkait: '
                                        . $bermasalah->pluck('no_surat_jalan')->implode(', ')
                                        . '. Batalkan pilihan pengiriman tersebut lalu coba lagi.'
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
