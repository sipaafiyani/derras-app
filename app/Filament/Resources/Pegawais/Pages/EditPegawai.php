<?php

namespace App\Filament\Resources\Pegawais\Pages;

use App\Filament\Resources\Pegawais\PegawaiResource;
use App\Models\Pegawai;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditPegawai extends EditRecord
{
    protected static string $resource = PegawaiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, Pegawai $record) {
                    if ($alasan = $record->alasanTidakBisaDihapus()) {
                        Notification::make()
                            ->title('Tidak bisa menghapus pegawai')
                            ->body($alasan)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }
}
