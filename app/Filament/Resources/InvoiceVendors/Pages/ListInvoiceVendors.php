<?php

namespace App\Filament\Resources\InvoiceVendors\Pages;

use App\Filament\Resources\InvoiceVendors\InvoiceVendorResource;
use Filament\Resources\Pages\ListRecords;

// Sengaja tidak ada CreateAction -- InvoiceVendor cuma bisa dibuat lewat bulk action "Buat
// Surat Jalan & Invoice" di ProduksiEksternalsTable, lihat dokblok InvoiceVendorResource.
class ListInvoiceVendors extends ListRecords
{
    protected static string $resource = InvoiceVendorResource::class;
}
