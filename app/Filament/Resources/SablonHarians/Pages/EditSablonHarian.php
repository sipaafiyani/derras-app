<?php

namespace App\Filament\Resources\SablonHarians\Pages;

use App\Filament\Resources\SablonHarians\SablonHarianResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSablonHarian extends EditRecord
{
    protected static string $resource = SablonHarianResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
