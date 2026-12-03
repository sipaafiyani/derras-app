<?php

namespace App\Filament\Resources\TagihanBrandRecords\Pages;

use App\Filament\Resources\TagihanBrandRecords\TagihanBrandRecordResource;
use App\Models\InvoiceBrand;
use App\Models\TagihanBrandRecord;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditTagihanBrandRecord extends EditRecord
{
    protected static string $resource = TagihanBrandRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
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
            DeleteAction::make()
                ->before(function (DeleteAction $action, TagihanBrandRecord $record) {
                    if ($alasan = $record->alasanTidakBisaDihapus()) {
                        Notification::make()
                            ->title('Tidak bisa menghapus batch')
                            ->body($alasan)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }

    /**
     * Sama seperti CreateTagihanBrandRecord::afterCreate() -- invoice_ids virtual, diambil
     * dari getRawState(). Sebelum sync(), invoice yang mau DILEPAS (ada di invoice lama tapi
     * tidak ada lagi di invoice_ids baru) dicek dulu lewat
     * TagihanBrandRecord::alasanTidakBisaMelepasInvoice() -- kalau ada yang tidak boleh
     * dilepas (sudah punya alokasi pembayaran), invoice itu TIDAK ikut dilepas (dikembalikan
     * ke daftar final) supaya data pembayaran tidak jadi yatim, dan user diberi tahu lewat
     * notifikasi kenapa.
     */
    protected function afterSave(): void
    {
        $rawState = $this->form->getRawState();
        $invoiceIdsBaru = collect($rawState['invoice_ids'] ?? [])->map(fn ($id) => (int) $id);

        /** @var TagihanBrandRecord $record */
        $record = $this->record;

        $invoiceIdsLama = $record->invoices()->pluck('invoice_brands.id');
        $mauDilepas = $invoiceIdsLama->diff($invoiceIdsBaru);

        $tidakBisaDilepas = [];

        foreach ($mauDilepas as $invoiceId) {
            $invoice = InvoiceBrand::find($invoiceId);

            if (! $invoice) {
                continue;
            }

            $alasan = $record->alasanTidakBisaMelepasInvoice($invoice);

            if ($alasan !== null) {
                $tidakBisaDilepas[] = $invoice;
                // Invoice ini WAJIB tetap ada di daftar final -- tidak boleh ikut ter-detach.
                $invoiceIdsBaru->push($invoiceId);
            }
        }

        $record->invoices()->sync($invoiceIdsBaru->unique()->all());
        $record->update(['total_tagihan' => $record->total_tagihan_invoice]);

        if (! empty($tidakBisaDilepas)) {
            Notification::make()
                ->title('Sebagian invoice tidak bisa dilepas dari batch ini')
                ->body(
                    'Invoice berikut sudah punya alokasi pembayaran di batch ini, jadi tetap dipertahankan: '
                    . collect($tidakBisaDilepas)->pluck('nomor_tagihan')->implode(', ') . '.'
                )
                ->warning()
                ->send();
        }
    }
}
