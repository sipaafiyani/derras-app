<?php

namespace App\Filament\Resources\OpnamePotongans\Pages;

use App\Filament\Resources\OpnamePotongans\OpnamePotonganResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOpnamePotongans extends ListRecords
{
    protected static string $resource = OpnamePotonganResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
