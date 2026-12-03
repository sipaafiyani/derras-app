<?php

namespace App\Filament\Resources\Pesanans\Pages;

use App\Filament\Resources\Pesanans\PesananResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePesanan extends CreateRecord
{
    protected static string $resource = PesananResource::class;

    // status tidak diisi lewat form -- selalu mulai 'pending' lewat default kolom di
    // migration (sama seperti TargetProduksi selalu mulai 'aktif').

    // Default Filament mengarahkan ke halaman edit record yang baru dibuat setelah create.
    // Di sini diarahkan balik ke index supaya alur "simpan -> kembali ke daftar" lebih
    // sesuai kebiasaan pengguna dan konsisten dengan resource lain.
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
