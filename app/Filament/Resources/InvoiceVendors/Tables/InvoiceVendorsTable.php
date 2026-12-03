<?php

namespace App\Filament\Resources\InvoiceVendors\Tables;

use App\Models\InvoiceVendor;
use App\Support\Angka;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class InvoiceVendorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('nomor')
                    ->label('Nomor')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('subkontraktor.nama_konveksi')
                    ->label('Vendor')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tanggal_tagihan')
                    ->date()
                    ->sortable(),
                TextColumn::make('total_tagihan')
                    ->label('Total Tagihan')
                    // Accessor model (bukan withSum()) -- total_tagihan = SUM(subtotal),
                    // kolom tunggal, ringan untuk skala aplikasi ini -- pola sama dengan
                    // catatan N+1 di InvoiceBrand::pembayaranDetails() (diterima di codebase
                    // ini untuk jumlah baris yang wajar).
                    ->state(fn (InvoiceVendor $record): float => $record->total_tagihan)
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd(),
                TextColumn::make('status_pembayaran')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (InvoiceVendor $record): string => match ($record->status_pembayaran) {
                        'dibatalkan' => 'Dibatalkan',
                        'lunas' => 'Lunas',
                        'sebagian_dibayar' => 'Sebagian Dibayar',
                        default => 'Belum Dibayar',
                    })
                    ->color(fn (InvoiceVendor $record): string => match ($record->status_pembayaran) {
                        'dibatalkan' => 'gray',
                        'lunas' => 'success',
                        'sebagian_dibayar' => 'warning',
                        default => 'danger',
                    }),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('subkontraktor_id')
                    ->label('Vendor')
                    ->relationship('subkontraktor', 'nama_konveksi')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->options([
                        'dibatalkan' => 'Dibatalkan',
                        'lunas' => 'Lunas',
                        'sebagian_dibayar' => 'Sebagian Dibayar',
                        'belum_dibayar' => 'Belum Dibayar',
                    ])
                    // Status turunan (bukan kolom asli) -- pola sama dengan SelectFilter
                    // 'status' di InvoiceBrandsTable.
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! $value) {
                            return $query;
                        }

                        $idsCocok = InvoiceVendor::query()
                            ->get()
                            ->filter(fn (InvoiceVendor $invoiceVendor): bool => $invoiceVendor->status_pembayaran === $value)
                            ->pluck('id');

                        return $query->whereIn('id', $idsCocok);
                    }),
                TernaryFilter::make('dibatalkan_at')
                    ->label('Dibatalkan')
                    ->nullable(),
            ])
            ->recordActions([
                ViewAction::make(),
                // ->url() + ->openUrlInNewTab() supaya PDF buka di tab baru & bisa langsung
                // Ctrl+P -- pola sama dengan "Cetak Invoice" di InvoiceBrandsTable.
                // ->visible() disembunyikan untuk invoice yang sudah dibatalkan -- tidak
                // masuk akal cetak dokumen untuk invoice batal.
                Action::make('cetakSuratJalan')
                    ->label('Cetak Surat Jalan')
                    ->icon(Heroicon::OutlinedTruck)
                    ->color('gray')
                    ->visible(fn (InvoiceVendor $record): bool => ! $record->sudah_dibatalkan)
                    ->url(fn (InvoiceVendor $record): string => route('invoice-vendor.surat-jalan.cetak', $record))
                    ->openUrlInNewTab(),
                Action::make('cetakInvoice')
                    ->label('Cetak Invoice')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->visible(fn (InvoiceVendor $record): bool => ! $record->sudah_dibatalkan)
                    ->url(fn (InvoiceVendor $record): string => route('invoice-vendor.cetak', $record))
                    ->openUrlInNewTab(),
                // visible() dicek DUA kondisi: belum dibatalkan DAN belum ada pembayaran --
                // supaya tombol otomatis hilang untuk kedua kasus itu, bukan cuma menunggu
                // error muncul setelah diklik (guard di InvoiceVendor::batalkan() sendiri
                // tetap jadi lapis kedua lewat try-catch di bawah, jaga-jaga race condition
                // -- mis. ada pembayaran baru masuk di antara render tombol & klik).
                Action::make('batalkan')
                    ->label('Batalkan')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (InvoiceVendor $record): bool => ! $record->sudah_dibatalkan && $record->total_dibayar == 0)
                    ->requiresConfirmation()
                    ->modalDescription('Invoice ini akan dibatalkan dan seluruh kiriman vendor yang tertaut akan bisa ditagih ulang di invoice lain. Lanjutkan?')
                    ->action(function (InvoiceVendor $record) {
                        try {
                            $record->batalkan();
                        } catch (Throwable $e) {
                            Notification::make()
                                ->title('Tidak bisa membatalkan invoice')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Invoice "' . $record->nomor . '" dibatalkan.')
                            ->body('Seluruh kiriman vendor yang tertaut sudah dilepas, bisa ditagih ulang lewat invoice lain.')
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            /** @var Collection<int, InvoiceVendor> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (InvoiceVendor $invoiceVendor): bool => $invoiceVendor->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian tagihan tidak bisa dihapus')
                                    ->body(
                                        'Tagihan berikut masih punya data pembayaran terkait: '
                                        . $bermasalah->pluck('nomor')->implode(', ')
                                        . '. Batalkan pilihan tagihan tersebut lalu coba lagi.'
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
