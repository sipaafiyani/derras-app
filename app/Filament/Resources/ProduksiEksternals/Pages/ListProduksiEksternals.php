<?php

namespace App\Filament\Resources\ProduksiEksternals\Pages;

use App\Filament\Resources\ProduksiEksternals\ProduksiEksternalResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProduksiEksternals extends ListRecords
{
    protected static string $resource = ProduksiEksternalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
