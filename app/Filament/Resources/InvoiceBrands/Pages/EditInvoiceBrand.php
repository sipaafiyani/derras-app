<?php

namespace App\Filament\Resources\InvoiceBrands\Pages;

use App\Filament\Resources\InvoiceBrands\InvoiceBrandResource;
use App\Models\InvoiceBrand;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditInvoiceBrand extends EditRecord
{
    protected static string $resource = InvoiceBrandResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, InvoiceBrand $record) {
                    if ($alasan = $record->alasanTidakBisaDihapus()) {
                        Notification::make()
                            ->title('Tidak bisa menghapus tagihan')
                            ->body($alasan)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }
}
