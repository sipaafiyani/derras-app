<?php

namespace App\Filament\Resources\Pengirimen\Pages;

use App\Filament\Resources\Pengirimen\PengirimanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPengirimen extends ListRecords
{
    protected static string $resource = PengirimanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
