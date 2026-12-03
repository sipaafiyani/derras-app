<?php

namespace App\Filament\Resources\PenyesuaianPotongans\Pages;

use App\Filament\Resources\PenyesuaianPotongans\PenyesuaianPotonganResource;
use App\Filament\Resources\PenyesuaianPotongans\Pages\Concerns\PeringatanStokPotonganMinus;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPenyesuaianPotongan extends EditRecord
{
    use PeringatanStokPotonganMinus;

    protected static string $resource = PenyesuaianPotonganResource::class;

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
