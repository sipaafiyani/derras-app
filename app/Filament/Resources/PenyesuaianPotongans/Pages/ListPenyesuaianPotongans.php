<?php

namespace App\Filament\Resources\PenyesuaianPotongans\Pages;

use App\Filament\Resources\PenyesuaianPotongans\PenyesuaianPotonganResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPenyesuaianPotongans extends ListRecords
{
    protected static string $resource = PenyesuaianPotonganResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
