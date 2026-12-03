<?php

namespace App\Filament\Resources\Pembayarans\Pages;

use App\Filament\Resources\Pembayarans\PembayaranResource;
use Filament\Resources\Pages\ListRecords;

// Sengaja tidak ada CreateAction lagi -- lihat dokblok PembayaranResource, pembayaran cuma
// boleh dibuat lewat Tagihan Batch sekarang.
class ListPembayarans extends ListRecords
{
    protected static string $resource = PembayaranResource::class;
}
