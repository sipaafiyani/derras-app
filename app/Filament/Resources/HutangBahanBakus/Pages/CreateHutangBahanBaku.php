<?php

namespace App\Filament\Resources\HutangBahanBakus\Pages;

use App\Filament\Resources\HutangBahanBakus\HutangBahanBakuResource;
use App\Models\HutangBahanBakuTransaksi;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateHutangBahanBaku extends CreateRecord
{
    protected static string $resource = HutangBahanBakuResource::class;

    /**
     * DB::transaction() eksplisit sesuai permintaan -- satu insert() tunggal di sini
     * sebenarnya sudah atomik dengan sendirinya (dan Filament CreateRecord::create() juga
     * sudah membungkus seluruh alur dalam transaction-nya sendiri, pola yang sama seperti
     * dibuktikan di CreateProduksiHarian/CreateProduksiEksternal), transaction eksplisit di
     * sini murni mendokumentasikan niat dengan jelas + pertahanan berlapis, bukan karena
     * ada celah nyata tanpanya.
     */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(fn (): HutangBahanBakuTransaksi => HutangBahanBakuTransaksi::create($data));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
