<?php

namespace App\Filament\Resources\TagihanBrandRecords\Pages;

use App\Filament\Resources\TagihanBrandRecords\TagihanBrandRecordResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTagihanBrandRecords extends ListRecords
{
    protected static string $resource = TagihanBrandRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
