<?php

namespace App\Filament\Resources\PembayaranVendors\Pages;

use App\Filament\Resources\PembayaranVendors\PembayaranVendorResource;
use Filament\Resources\Pages\ListRecords;

// Sengaja tidak ada CreateAction -- lihat dokblok PembayaranVendorResource, pembayaran cuma
// boleh dibuat lewat tab "Riwayat Pembayaran" di halaman detail Invoice Vendor.
class ListPembayaranVendors extends ListRecords
{
    protected static string $resource = PembayaranVendorResource::class;
}
