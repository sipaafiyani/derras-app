<?php

namespace App\Filament\Resources\ProduksiHarians\Pages;

use App\Filament\Resources\ProduksiHarians\ProduksiHarianResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProduksiHarians extends ListRecords
{
    protected static string $resource = ProduksiHarianResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
