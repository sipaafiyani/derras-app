<?php

namespace App\Filament\Resources\Subkontraktors\Pages;

use App\Filament\Resources\Subkontraktors\SubkontraktorResource;
use App\Models\Subkontraktor;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditSubkontraktor extends EditRecord
{
    protected static string $resource = SubkontraktorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, Subkontraktor $record) {
                    if ($alasan = $record->alasanTidakBisaDihapus()) {
                        Notification::make()
                            ->title('Tidak bisa menghapus subkontraktor')
                            ->body($alasan)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }
}
