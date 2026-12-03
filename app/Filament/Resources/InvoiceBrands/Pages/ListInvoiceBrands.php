<?php

namespace App\Filament\Resources\InvoiceBrands\Pages;

use App\Filament\Resources\InvoiceBrands\InvoiceBrandResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListInvoiceBrands extends ListRecords
{
    protected static string $resource = InvoiceBrandResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
