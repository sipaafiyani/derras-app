<?php

namespace App\Filament\Resources\PembayaranVendors\Pages;

use App\Filament\Resources\PembayaranVendors\PembayaranVendorResource;
use Filament\Resources\Pages\ViewRecord;

// Sengaja tidak ada EditPembayaranVendor -- qty/nominal immutable setelah dibuat, pola sama
// dengan ViewPembayaran (brand). Kalau ada kesalahan input, jalan keluarnya hapus lalu buat
// ulang lewat tab "Riwayat Pembayaran" di halaman detail Invoice Vendor.
class ViewPembayaranVendor extends ViewRecord
{
    protected static string $resource = PembayaranVendorResource::class;
}
