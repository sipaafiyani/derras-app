<?php

namespace App\Filament\Resources\TagihanBrandRecords\Tables;

use App\Models\TagihanBrandRecord;
use App\Support\Angka;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class TagihanBrandRecordsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('id')
                    ->label('Batch #')
                    ->sortable(),
                TextColumn::make('brand.nama_brand')
                    ->label('Brand')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tanggal_buat')
                    ->label('Tanggal Dibuat')
                    ->date()
                    ->sortable(),
                // withCount()/withSum() tidak dipakai di sini (beda dari InvoiceBrandsTable)
                // karena "jumlah_invoice"/"total_tagihan_invoice" masing-masing butuh JOIN ke
                // invoice_brand_details (perkalian qty x harga_satuan) -- dipanggil langsung
                // dari accessor model per baris, sama seperti kolom 'total_nilai' di
                // InvoiceBrandsTable. Cukup ringan untuk skala aplikasi ini (jumlah batch
                // jauh lebih sedikit dari jumlah invoice/pengiriman).
                TextColumn::make('jumlah_invoice')
                    ->label('Jumlah Invoice')
                    ->state(fn (TagihanBrandRecord $record): int => $record->invoices()->count())
                    ->alignEnd(),
                TextColumn::make('total_tagihan_invoice')
                    ->label('Total Tagihan')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd(),
                TextColumn::make('total_dibayar')
                    ->label('Total Dibayar')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd(),
                TextColumn::make('status_otomatis')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'lunas' => 'Lunas',
                        'sebagian' => 'Sebagian Dibayar',
                        default => 'Belum Dibayar',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'lunas' => 'success',
                        'sebagian' => 'warning',
                        default => 'danger',
                    }),
            ])
            ->defaultSort('tanggal_buat', 'desc')
            ->filters([
                SelectFilter::make('brand_id')
                    ->label('Brand')
                    ->relationship('brand', 'nama_brand')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                // ->url() + ->openUrlInNewTab() (bukan ->action()) supaya Filament merender
                // anchor <a target="_blank"> sungguhan -- PDF buka di tab baru & bisa langsung
                // Ctrl+P. Pola sama dengan tombol "Cetak Invoice" di InvoiceBrandsTable.
                Action::make('cetakBatch')
                    ->label('Cetak Detail')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (TagihanBrandRecord $record): string => route('tagihan-batch.cetak', $record))
                    ->openUrlInNewTab(),
                Action::make('cetakBatchRingkas')
                    ->label('Cetak Ringkas')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (TagihanBrandRecord $record): string => route('tagihan-batch.cetak', ['tagihanBrandRecord' => $record, 'tipe' => 'ringkas']))
                    ->openUrlInNewTab(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            /** @var Collection<int, TagihanBrandRecord> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (TagihanBrandRecord $tagihanBrand): bool => $tagihanBrand->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian batch tidak bisa dihapus')
                                    ->body(
                                        'Batch berikut masih punya data pembayaran terkait: '
                                        . $bermasalah->pluck('id')->map(fn ($id) => "#{$id}")->implode(', ')
                                        . '. Batalkan pilihan batch tersebut lalu coba lagi.'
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
