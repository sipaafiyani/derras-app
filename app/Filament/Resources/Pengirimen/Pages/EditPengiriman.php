<?php

namespace App\Filament\Resources\Pengirimen\Pages;

use App\Filament\Resources\Pengirimen\PengirimanResource;
use App\Models\InvoiceBrandDetail;
use App\Models\Pengiriman;
use App\Support\Angka;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditPengiriman extends EditRecord
{
    protected static string $resource = PengirimanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cetakSuratJalan')
                ->label('Cetak Surat Jalan')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (Pengiriman $record): string => route('pengiriman.surat-jalan.cetak', $record))
                ->openUrlInNewTab(),
            DeleteAction::make()
                ->before(function (DeleteAction $action, Pengiriman $record) {
                    if ($alasan = $record->alasanTidakBisaDihapus()) {
                        Notification::make()
                            ->title('Tidak bisa menghapus pengiriman')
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
     * DB -- lihat urutan hook Filament EditRecord::save(): validate() -> beforeSave hook ->
     * saveRelationships() (di sinilah baris PengirimanDetail dihapus/diupdate) ->
     * handleRecordUpdate() -> afterSave hook. beforeSave() ini WAJIB jalan sebelum
     * saveRelationships(), supaya baris yang mau dihapus/dikurangi qty-nya bisa dicegat DULU
     * sebelum benar-benar hilang dari database.
     *
     * $this->form->getRawState() dipakai (bukan $this->data yang sudah divalidasi/dehidrasi
     * penuh) supaya bisa baca isi Repeater APA ADANYA -- key tiap item existing (yang sudah
     * tersimpan di DB, bukan baris baru yang baru ditambah lewat tombol "Tambah artikel")
     * SELALU berformat "record-{id}" (konvensi internal Filament Repeater::relationship(),
     * lihat vendor/filament/forms/src/Components/Repeater.php fillFromRelationship()/
     * saveToRelationship() -- dipakai persis dengan cara yang sama di sini untuk mendeteksi
     * baris mana yang AKAN dihapus/diubah, TANPA menunggu Filament benar-benar
     * mengeksekusinya).
     */
    protected function beforeSave(): void
    {
        /** @var Pengiriman $pengiriman */
        $pengiriman = $this->getRecord();
        $invoiceBrand = $pengiriman->invoiceBrand;

        // Pengiriman lama (sebelum fitur auto-invoice ini ada) tidak punya InvoiceBrand
        // terkait sama sekali -- tidak ada yang perlu dijaga.
        if (! $invoiceBrand) {
            return;
        }

        $rawState = $this->form->getRawState();
        $detailRowsBaru = $rawState['details'] ?? [];

        foreach ($pengiriman->details as $pengirimanDetail) {
            /** @var InvoiceBrandDetail|null $invoiceBrandDetail */
            $invoiceBrandDetail = $invoiceBrand->detail()
                ->where('pengiriman_detail_id', $pengirimanDetail->id)
                ->first();

            // Baris pengiriman ini belum (atau tidak lagi) punya baris tagihan terkait di
            // invoice otomatis ini -- aman, tidak ada yang dijaga.
            if (! $invoiceBrandDetail) {
                continue;
            }

            $key = "record-{$pengirimanDetail->id}";

            if (! array_key_exists($key, $detailRowsBaru)) {
                // Baris ini AKAN dihapus dari Pengiriman (tidak ada lagi di form yang mau
                // disimpan) -- kalau baris tagihannya sudah ada pembayaran, batalkan seluruh
                // proses simpan sebelum Filament sempat menghapusnya.
                if ($invoiceBrandDetail->qty_dibayar > 0) {
                    $this->tolakSimpan(
                        'Baris "' . $pengirimanDetail->artikelVariant->nama_lengkap . '" sudah punya pembayaran'
                        . " di invoice \"{$invoiceBrand->nomor_tagihan}\" (qty dibayar: {$invoiceBrandDetail->qty_dibayar} pcs),"
                        . ' jadi tidak bisa dihapus dari pengiriman ini.'
                    );
                }

                // Dipastikan AMAN (belum ada pembayaran) -- baris InvoiceBrandDetail ini
                // dihapus DI SINI JUGA (bukan ditunda ke afterSave()), supaya FK
                // invoice_brand_details.pengiriman_detail_id (RESTRICT, bukan cascade) tidak
                // menghalangi Filament sendiri menghapus baris PengirimanDetail ini nanti di
                // saveRelationships() -- itu terjadi SEBELUM afterSave() sempat jalan (lihat
                // urutan hook di dokblok method ini), jadi kalau baris InvoiceBrandDetail
                // dibiarkan sampai afterSave(), Filament akan lebih dulu menabrak FK
                // constraint mentah saat mencoba menghapus PengirimanDetail-nya (ketahuan
                // lewat pengujian nyata, bukan cuma dugaan).
                $invoiceBrandDetail->delete();

                continue;
            }

            $qtyBaru = (int) (Angka::parse($detailRowsBaru[$key]['jumlah_dikirim'] ?? null) ?? 0);

            if ($qtyBaru < $invoiceBrandDetail->qty_dibayar) {
                $this->tolakSimpan(
                    'Jumlah kirim "' . $pengirimanDetail->artikelVariant->nama_lengkap . '" tidak boleh diturunkan'
                    . " sampai di bawah qty yang sudah dibayar di invoice \"{$invoiceBrand->nomor_tagihan}\""
                    . " ({$invoiceBrandDetail->qty_dibayar} pcs)."
                );
            }
        }
    }

    private function tolakSimpan(string $pesan): void
    {
        Notification::make()
            ->title('Tidak bisa menyimpan perubahan pengiriman ini')
            ->body($pesan)
            ->danger()
            ->send();

        $this->halt();
    }

    /**
     * Sinkronkan InvoiceBrand yang otomatis ke-generate dari Pengiriman ini (lihat
     * App\Filament\Resources\Pengirimen\Pages\CreatePengiriman::afterCreate()) supaya tetap
     * mengikuti perubahan baris Pengiriman -- baris baru dapat baris tagihan baru, qty yang
     * berubah ikut disesuaikan, baris yang dihapus (sudah lolos guard beforeSave() di atas,
     * dijamin belum ada pembayaran) ikut dihapus dari invoice.
     */
    protected function afterSave(): void
    {
        /** @var Pengiriman $pengiriman */
        $pengiriman = $this->getRecord();
        $invoiceBrand = $pengiriman->invoiceBrand;

        if (! $invoiceBrand) {
            return;
        }

        $idPengirimanDetailSaatIni = $pengiriman->details()->pluck('id');

        foreach ($pengiriman->details as $pengirimanDetail) {
            $invoiceBrandDetail = $invoiceBrand->detail()
                ->where('pengiriman_detail_id', $pengirimanDetail->id)
                ->first();

            if (! $invoiceBrandDetail) {
                $invoiceBrand->detail()->create([
                    'pengiriman_detail_id' => $pengirimanDetail->id,
                    'qty' => $pengirimanDetail->jumlah_dikirim,
                ]);

                continue;
            }

            if ((int) $invoiceBrandDetail->qty !== (int) $pengirimanDetail->jumlah_dikirim) {
                $invoiceBrandDetail->update(['qty' => $pengirimanDetail->jumlah_dikirim]);
            }
        }

        // Jaring pengaman tambahan (bukan jalur utama -- baris yang AMAN dihapus sudah
        // dihapus lebih dulu di beforeSave(), sebelum Filament sendiri menghapus
        // PengirimanDetail-nya via saveRelationships()) -- membersihkan baris InvoiceBrandDetail
        // yatim mana pun yang pengiriman_detail_id-nya sudah tidak ada lagi di Pengiriman ini,
        // kalau-kalau ada jalur lain di masa depan yang menghapus PengirimanDetail tanpa
        // lewat beforeSave() ini.
        $invoiceBrand->detail()
            ->whereNotNull('pengiriman_detail_id')
            ->whereNotIn('pengiriman_detail_id', $idPengirimanDetailSaatIni)
            ->get()
            ->each(fn (InvoiceBrandDetail $d) => $d->delete());
    }
}
