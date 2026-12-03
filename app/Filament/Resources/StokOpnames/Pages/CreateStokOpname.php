<?php

namespace App\Filament\Resources\StokOpnames\Pages;

use App\Filament\Resources\StokOpnames\StokOpnameResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStokOpname extends CreateRecord
{
    protected static string $resource = StokOpnameResource::class;

    // Setelah dibuat, langsung ke halaman edit -- di situ user "Generate Detail" lalu
    // mengisi hitungan fisik (beda dari resource lain yang balik ke index).
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
