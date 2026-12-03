<?php

namespace App\Filament\Resources\ProduksiEksternals\Pages;

use App\Filament\Resources\ProduksiEksternals\ProduksiEksternalResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProduksiEksternal extends EditRecord
{
    protected static string $resource = ProduksiEksternalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
