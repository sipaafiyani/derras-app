<?php

namespace App\Filament\Resources\ProduksiHarians\Pages;

use App\Filament\Resources\ProduksiHarians\ProduksiHarianResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProduksiHarian extends EditRecord
{
    protected static string $resource = ProduksiHarianResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
