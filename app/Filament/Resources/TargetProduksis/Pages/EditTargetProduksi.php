<?php

namespace App\Filament\Resources\TargetProduksis\Pages;

use App\Filament\Resources\TargetProduksis\TargetProduksiResource;
use App\Models\TargetProduksi;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditTargetProduksi extends EditRecord
{
    protected static string $resource = TargetProduksiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, TargetProduksi $record) {
                    if ($alasan = $record->alasanTidakBisaDihapus()) {
                        Notification::make()
                            ->title('Tidak bisa menghapus target produksi')
                            ->body($alasan)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }
}
