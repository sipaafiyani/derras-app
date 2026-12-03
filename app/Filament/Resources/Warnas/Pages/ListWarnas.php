<?php

namespace App\Filament\Resources\Warnas\Pages;

use App\Filament\Resources\Warnas\WarnaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWarnas extends ListRecords
{
    protected static string $resource = WarnaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
