<?php

namespace App\Filament\Resources\PenyesuaianStoks\Pages;

use App\Filament\Resources\PenyesuaianStoks\Pages\Concerns\PeringatanStokMinus;
use App\Filament\Resources\PenyesuaianStoks\PenyesuaianStokResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePenyesuaianStok extends CreateRecord
{
    use PeringatanStokMinus;

    protected static string $resource = PenyesuaianStokResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
