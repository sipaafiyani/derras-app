<?php

namespace App\Filament\Resources\PemakaianBahanHarians\Pages;

use App\Filament\Resources\PemakaianBahanHarians\PemakaianBahanHarianResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPemakaianBahanHarians extends ListRecords
{
    protected static string $resource = PemakaianBahanHarianResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
