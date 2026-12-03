<?php

namespace App\Filament\Resources\InvoiceVendors\Pages;

use App\Filament\Resources\InvoiceVendors\InvoiceVendorResource;
use App\Models\InvoiceVendor;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ViewInvoiceVendor extends ViewRecord
{
    protected static string $resource = InvoiceVendorResource::class;

    /**
     * Aksi cetak + "Batalkan" disediakan di sini juga (bukan cuma di InvoiceVendorsTable),
     * pola sama persis dengan ViewInvoiceBrand -- supaya bisa dipakai langsung dari halaman
     * detail invoice, bukan cuma dari daftar.
     */
    protected function getHeaderActions(): array
    {
        return [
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
            // Lihat dokblok lengkap guard visible() + try-catch di
            // InvoiceVendorsTable::configure() -- perilakunya persis sama, cuma disediakan
            // di dua tempat (daftar & detail).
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
        ];
    }
}
