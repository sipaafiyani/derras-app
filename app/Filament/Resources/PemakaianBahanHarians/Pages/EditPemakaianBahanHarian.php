<?php

namespace App\Filament\Resources\PemakaianBahanHarians\Pages;

use App\Filament\Resources\PemakaianBahanHarians\PemakaianBahanHarianResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPemakaianBahanHarian extends EditRecord
{
    protected static string $resource = PemakaianBahanHarianResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
