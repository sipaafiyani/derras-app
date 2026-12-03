<?php

namespace App\Filament\Resources\TargetProduksis\Pages;

use App\Filament\Resources\TargetProduksis\TargetProduksiResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTargetProduksi extends CreateRecord
{
    protected static string $resource = TargetProduksiResource::class;

    // status tidak diisi lewat form (lihat TargetProduksiForm) -- selalu mulai 'aktif'
    // lewat default kolom di migration, jadi tidak perlu di-set manual di sini.

    // Default Filament mengarahkan ke halaman edit record yang baru dibuat setelah create.
    // Di sini diarahkan balik ke index supaya alur "simpan -> kembali ke daftar" lebih sesuai
    // kebiasaan pengguna dan konsisten dengan resource lain.
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
