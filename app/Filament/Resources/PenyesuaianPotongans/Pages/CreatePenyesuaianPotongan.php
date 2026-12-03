<?php

namespace App\Filament\Resources\PenyesuaianPotongans\Pages;

use App\Filament\Resources\PenyesuaianPotongans\PenyesuaianPotonganResource;
use App\Filament\Resources\PenyesuaianPotongans\Pages\Concerns\PeringatanStokPotonganMinus;
use Filament\Resources\Pages\CreateRecord;

class CreatePenyesuaianPotongan extends CreateRecord
{
    use PeringatanStokPotonganMinus;

    protected static string $resource = PenyesuaianPotonganResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
