<?php

namespace App\Filament\Resources\KasbonTransaksis\Pages;

use App\Filament\Resources\KasbonTransaksis\KasbonTransaksiResource;
use App\Models\KasbonTransaksi;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateKasbonTransaksi extends CreateRecord
{
    protected static string $resource = KasbonTransaksiResource::class;

    /**
     * DB::transaction() eksplisit -- lihat catatan yang sama di
     * CreateHutangBahanBaku::handleRecordCreation().
     */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(fn (): KasbonTransaksi => KasbonTransaksi::create($data));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
