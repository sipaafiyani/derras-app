<?php

namespace App\Filament\Resources\SablonHarians\Pages;

use App\Filament\Resources\SablonHarians\SablonHarianResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSablonHarian extends CreateRecord
{
    protected static string $resource = SablonHarianResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
