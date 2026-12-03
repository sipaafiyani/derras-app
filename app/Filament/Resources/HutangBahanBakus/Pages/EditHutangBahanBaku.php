<?php

namespace App\Filament\Resources\HutangBahanBakus\Pages;

use App\Filament\Resources\HutangBahanBakus\HutangBahanBakuResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditHutangBahanBaku extends EditRecord
{
    protected static string $resource = HutangBahanBakuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * DB::transaction() eksplisit -- lihat catatan yang sama di
     * CreateHutangBahanBaku::handleRecordCreation().
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $record->update($data);

            return $record;
        });
    }
}
