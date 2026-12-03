<?php

namespace App\Filament\Resources\Pembayarans\Pages;

use App\Filament\Resources\Pembayarans\PembayaranResource;
use Filament\Resources\Pages\ViewRecord;

// Sengaja tidak ada EditPembayaran -- qty_dibayar/nominal_dibayar immutable setelah
// dibuat (lihat catatan yang sama di PembayaranRelationManager::table()). Halaman ini
// read-only, kalau ada kesalahan input jalan keluarnya hapus lalu buat ulang.
class ViewPembayaran extends ViewRecord
{
    protected static string $resource = PembayaranResource::class;
}
