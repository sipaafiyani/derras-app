<?php

namespace App\Filament\Resources\Pesanans\Pages;

use App\Filament\Resources\Pesanans\PesananResource;
use App\Models\Pesanan;
use App\Support\Angka;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditPesanan extends EditRecord
{
    protected static string $resource = PesananResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, Pesanan $record) {
                    if ($alasan = $record->alasanTidakBisaDihapus()) {
                        Notification::make()
                            ->title('Tidak bisa menghapus pesanan')
                            ->body($alasan)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }

    /**
     * Cek SEBELUM Repeater 'details' (relationship) benar-benar menyimpan perubahannya ke
     * DB -- pola & alasan yang sama persis dengan
     * App\Filament\Resources\Pengirimen\Pages\EditPengiriman::beforeSave() (lihat dokblok
     * lengkap di sana): baris item pesanan yang mau dihapus/dikurangi jumlah_dipesan-nya
     * harus dicegat DULU kalau sudah ada pengiriman yang memenuhinya, sebelum Filament
     * sendiri mencoba menghapus/mengubah baris itu di saveRelationships() -- kalau
     * dibiarkan, baris yang masih dipakai pengiriman_details.pesanan_detail_id (RESTRICT)
     * akan menabrak FK constraint mentah di SQL.
     */
    protected function beforeSave(): void
    {
        /** @var Pesanan $pesanan */
        $pesanan = $this->getRecord();

        $rawState = $this->form->getRawState();
        $detailRowsBaru = $rawState['details'] ?? [];

        foreach ($pesanan->details as $detail) {
            $key = "record-{$detail->id}";

            if (! array_key_exists($key, $detailRowsBaru)) {
                // Baris ini AKAN dihapus dari pesanan (tidak ada lagi di form yang mau
                // disimpan) -- tolak kalau sudah ada pengiriman terkait.
                if ($alasan = $detail->alasanTidakBisaDihapus()) {
                    $this->tolakSimpan($alasan);
                }

                continue;
            }

            $jumlahBaru = (int) (Angka::parse($detailRowsBaru[$key]['jumlah_dipesan'] ?? null) ?? 0);

            if ($jumlahBaru < $detail->jumlah_terkirim) {
                $this->tolakSimpan(
                    'Jumlah dipesan "' . $detail->artikelVariant->nama_lengkap . '" tidak boleh diturunkan'
                    . " sampai di bawah yang sudah terkirim ({$detail->jumlah_terkirim} pcs)."
                );
            }
        }
    }

    private function tolakSimpan(string $pesan): void
    {
        Notification::make()
            ->title('Tidak bisa menyimpan perubahan pesanan ini')
            ->body($pesan)
            ->danger()
            ->send();

        $this->halt();
    }
}
