<?php

namespace App\Filament\Resources\Subkontraktors\Pages;

use App\Filament\Resources\Subkontraktors\SubkontraktorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSubkontraktors extends ListRecords
{
    protected static string $resource = SubkontraktorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
