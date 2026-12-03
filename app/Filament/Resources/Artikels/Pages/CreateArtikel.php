<?php

namespace App\Filament\Resources\Artikels\Pages;

use App\Filament\Resources\Artikels\ArtikelResource;
use App\Models\Ukuran;
use App\Models\Warna;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateArtikel extends CreateRecord
{
    protected static string $resource = ArtikelResource::class;

    // Default Filament mengarahkan ke halaman edit record yang baru dibuat setelah create.
    // Di sini diarahkan balik ke index supaya alur "simpan -> kembali ke daftar" lebih sesuai
    // kebiasaan pengguna dan konsisten dengan resource lain.
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * warna_ids/ukuran_ids di ArtikelForm sengaja ->dehydrated(false) (bukan kolom asli di
     * tabel artikels) -- diambil dari getRawState() (state Livewire mentah, masih menyimpan
     * SEMUA field termasuk yang dehydrated(false)), bukan dari $data yang dipakai
     * handleRecordCreation() (yang sudah difilter dehidrasi dan tidak akan berisi kedua key
     * ini sama sekali).
     *
     * warna_ids BOLEH kosong (artikel "polos" tanpa varian warna, field-nya sudah tidak
     * ->required() lagi di ArtikelForm) -- cuma ukuran_ids yang WAJIB terisi untuk bisa
     * generate varian sama sekali. Guard SEBELUMNYA "kalau salah satu kosong, skip total"
     * SALAH untuk kasus ini: warna_ids kosong + ukuran_ids terisi seharusnya tetap
     * menghasilkan varian (warna_id null), bukan tidak menghasilkan varian apa pun.
     */
    protected function afterCreate(): void
    {
        $rawState = $this->form->getRawState();
        $warnaIds = $rawState['warna_ids'] ?? [];
        $ukuranIds = $rawState['ukuran_ids'] ?? [];

        if (empty($ukuranIds)) {
            return;
        }

        $warnas = empty($warnaIds) ? collect() : Warna::query()->whereIn('id', $warnaIds)->get();
        $ukurans = Ukuran::query()->whereIn('id', $ukuranIds)->get();

        $variants = $this->record->generateVarian($warnas, $ukurans);

        Notification::make()
            ->title("Artikel berhasil dibuat dengan {$variants->count()} varian.")
            ->success()
            ->send();
    }

    /**
     * Notifikasi default "Created" digantikan oleh notifikasi custom di afterCreate() yang
     * menyebutkan jumlah varian -- supaya tidak dobel notifikasi untuk satu aksi submit.
     */
    protected function getCreatedNotification(): ?Notification
    {
        return null;
    }
}
