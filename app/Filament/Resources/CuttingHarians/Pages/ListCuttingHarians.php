<?php

namespace App\Filament\Resources\CuttingHarians\Pages;

use App\Filament\Resources\CuttingHarians\CuttingHarianResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCuttingHarians extends ListRecords
{
    protected static string $resource = CuttingHarianResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
