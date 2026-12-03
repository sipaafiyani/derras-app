<?php

namespace App\Filament\Resources\SablonHarians\Pages;

use App\Filament\Resources\SablonHarians\SablonHarianResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSablonHarians extends ListRecords
{
    protected static string $resource = SablonHarianResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
