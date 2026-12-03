<?php

namespace App\Filament\Resources\CuttingHarians\Pages;

use App\Filament\Resources\CuttingHarians\CuttingHarianResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCuttingHarian extends EditRecord
{
    protected static string $resource = CuttingHarianResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
