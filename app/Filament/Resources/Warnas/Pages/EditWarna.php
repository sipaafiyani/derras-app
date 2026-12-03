<?php

namespace App\Filament\Resources\Warnas\Pages;

use App\Filament\Resources\Warnas\WarnaResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditWarna extends EditRecord
{
    protected static string $resource = WarnaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
