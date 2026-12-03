<?php

namespace App\Filament\Resources\KasbonTransaksis\Pages;

use App\Filament\Resources\KasbonTransaksis\KasbonTransaksiResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListKasbonTransaksis extends ListRecords
{
    protected static string $resource = KasbonTransaksiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
