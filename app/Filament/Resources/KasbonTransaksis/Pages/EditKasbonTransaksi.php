<?php

namespace App\Filament\Resources\KasbonTransaksis\Pages;

use App\Filament\Resources\KasbonTransaksis\KasbonTransaksiResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditKasbonTransaksi extends EditRecord
{
    protected static string $resource = KasbonTransaksiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn (): bool => ! $this->getRecord()->dihasilkan_otomatis),
        ];
    }

    /**
     * DB::transaction() eksplisit -- lihat catatan yang sama di
     * CreateHutangBahanBaku::handleRecordCreation(). KasbonTransaksi::booted() sudah
     * memblokir update baris otomatis lewat RuntimeException, jadi guard di sini murni
     * lapis UI (tombol sudah ->disabled() di form) -- bukan satu-satunya pertahanan.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $record->update($data);

            return $record;
        });
    }
}
