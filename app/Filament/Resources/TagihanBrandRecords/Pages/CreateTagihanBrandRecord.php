<?php

namespace App\Filament\Resources\TagihanBrandRecords\Pages;

use App\Filament\Resources\TagihanBrandRecords\TagihanBrandRecordResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTagihanBrandRecord extends CreateRecord
{
    protected static string $resource = TagihanBrandRecordResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * total_tagihan MASIH kolom asli NOT NULL tanpa default di tabel tagihan_brands (dipakai
     * baris "rekap periode" LAMA, TIDAK ikut dilonggarkan saat migration Fase 2 -- lihat
     * dokblok TagihanBrandRecord, cuma tanggal_mulai/tanggal_selesai yang dijadikan
     * nullable). Baris "batch invoice" BARU di sini tidak pernah mengisi field itu lewat
     * form (dihitung dinamis lewat accessor total_tagihan_invoice), jadi diisi placeholder
     * 0 dulu supaya INSERT awal tidak ditolak constraint NOT NULL -- langsung dikoreksi ke
     * nilai final yang benar di afterCreate() begitu invoice sudah di-sync.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['total_tagihan'] ??= 0;

        return $data;
    }

    /**
     * invoice_ids di TagihanBrandRecordForm sengaja ->dehydrated(false) (bukan kolom asli di
     * tabel tagihan_brands) -- diambil dari getRawState() (state Livewire mentah, masih
     * menyimpan SEMUA field termasuk yang dehydrated(false)), bukan dari $data yang dipakai
     * handleRecordCreation(). Pola sama persis dengan warna_ids/ukuran_ids di
     * App\Filament\Resources\Artikels\Pages\CreateArtikel.
     */
    protected function afterCreate(): void
    {
        $rawState = $this->form->getRawState();
        $invoiceIds = $rawState['invoice_ids'] ?? [];

        $this->record->invoices()->sync($invoiceIds);

        // total_tagihan kolom ASLI di tabel tagihan_brands -- disinkronkan sekali di sini
        // murni supaya baris batch BARU ini tetap punya nilai yang masuk akal kalau suatu
        // saat ditampilkan lewat query/laporan yang baca kolom asli itu langsung (bukan
        // accessor total_tagihan_invoice). BUKAN sumber kebenaran -- accessor
        // getTotalTagihanInvoiceAttribute() tetap yang selalu dipakai di seluruh UI Resource
        // ini (lihat dokblok TagihanBrandRecord), snapshot ini murni kompatibilitas.
        $this->record->update(['total_tagihan' => $this->record->total_tagihan_invoice]);
    }
}
