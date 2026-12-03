<?php

namespace App\Filament\Resources\PenyesuaianStoks\Pages;

use App\Filament\Resources\PenyesuaianStoks\Pages\Concerns\PeringatanStokMinus;
use App\Filament\Resources\PenyesuaianStoks\PenyesuaianStokResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPenyesuaianStok extends EditRecord
{
    use PeringatanStokMinus;

    protected static string $resource = PenyesuaianStokResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
