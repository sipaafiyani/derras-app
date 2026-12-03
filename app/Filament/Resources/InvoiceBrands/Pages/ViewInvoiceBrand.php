<?php

namespace App\Filament\Resources\InvoiceBrands\Pages;

use App\Filament\Resources\InvoiceBrands\InvoiceBrandResource;
use App\Models\InvoiceBrand;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewInvoiceBrand extends ViewRecord
{
    protected static string $resource = InvoiceBrandResource::class;

    /**
     * Sama persis dengan aksi "Batalkan"/"Aktifkan Kembali" di InvoiceBrandsTable -- lihat
     * dokblok InvoiceBrand::alasanTidakBisaDibatalkan(). Disediakan juga di sini supaya bisa
     * dipakai langsung dari halaman detail invoice, bukan cuma dari daftar.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('cetakInvoice')
                ->label('Cetak Invoice')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (InvoiceBrand $record): string => route('invoice-brand.cetak', $record))
                ->openUrlInNewTab(),
            EditAction::make(),
            Action::make('batalkan')
                ->label('Batalkan')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible(fn (InvoiceBrand $record): bool => ! $record->sudah_dibatalkan)
                ->disabled(fn (InvoiceBrand $record): bool => $record->alasanTidakBisaDibatalkan() !== null)
                ->schema([
                    Textarea::make('alasan_pembatalan')
                        ->label('Alasan Pembatalan')
                        ->nullable(),
                ])
                ->action(function (InvoiceBrand $record, array $data) {
                    if ($alasan = $record->alasanTidakBisaDibatalkan()) {
                        Notification::make()->title('Tidak bisa membatalkan tagihan')->body($alasan)->danger()->send();

                        return;
                    }

                    $record->update([
                        'dibatalkan_at' => now(),
                        'alasan_pembatalan' => $data['alasan_pembatalan'] ?? null,
                    ]);

                    Notification::make()->title('Tagihan "' . $record->nomor_tagihan . '" dibatalkan.')->success()->send();
                }),
            Action::make('aktifkanKembali')
                ->label('Aktifkan Kembali')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible(fn (InvoiceBrand $record): bool => $record->sudah_dibatalkan)
                ->requiresConfirmation()
                ->action(function (InvoiceBrand $record) {
                    $record->update(['dibatalkan_at' => null, 'alasan_pembatalan' => null]);

                    Notification::make()->title('Tagihan "' . $record->nomor_tagihan . '" diaktifkan kembali.')->success()->send();
                }),
        ];
    }
}
