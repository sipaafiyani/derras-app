<?php

namespace App\Filament\Resources\Subkontraktors\Pages;

use App\Filament\Resources\Subkontraktors\SubkontraktorResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSubkontraktor extends CreateRecord
{
    protected static string $resource = SubkontraktorResource::class;

    // Default Filament mengarahkan ke halaman edit record yang baru dibuat setelah create.
    // Di sini diarahkan balik ke index supaya alur "simpan -> kembali ke daftar" lebih sesuai
    // kebiasaan pengguna dan konsisten dengan resource lain.
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
