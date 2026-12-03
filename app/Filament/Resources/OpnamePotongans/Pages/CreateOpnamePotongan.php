<?php

namespace App\Filament\Resources\OpnamePotongans\Pages;

use App\Filament\Resources\OpnamePotongans\OpnamePotonganResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOpnamePotongan extends CreateRecord
{
    protected static string $resource = OpnamePotonganResource::class;

    // Setelah dibuat, langsung ke halaman edit -- pola sama CreateStokOpname (di situ user
    // "Generate Detail" lalu mengisi hitungan fisik).
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
