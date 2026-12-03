<?php

namespace App\Filament\Resources\Pengirimen\Pages;

use App\Filament\Resources\Pengirimen\PengirimanResource;
use App\Models\InvoiceBrand;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreatePengiriman extends CreateRecord
{
    protected static string $resource = PengirimanResource::class;

    // Default Filament mengarahkan ke halaman edit record yang baru dibuat setelah create.
    // Di sini diarahkan balik ke index supaya alur "simpan -> kembali ke daftar" lebih sesuai
    // kebiasaan pengguna dan konsisten dengan resource lain.
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Alur BARU -- 1 Pengiriman otomatis menghasilkan 1 InvoiceBrand (lihat dokblok
     * Pengiriman::invoiceBrand() & unique(pengiriman_id) di migration
     * alter_invoice_brands_add_pengiriman_id). SEBELUM perbaikan ini, kolom/relasinya
     * sudah ada tapi trigger yang benar-benar membuat InvoiceBrand-nya belum pernah
     * ditulis -- invoice tidak pernah ke-generate sama sekali (dilaporkan user).
     *
     * Dijalankan di afterCreate() (BUKAN Pengiriman::booted()) karena baris detail
     * (relationship 'details' lewat Repeater di PengirimanForm) baru benar-benar
     * tersimpan SETELAH record utama Pengiriman selesai dibuat -- InvoiceBrandDetail
     * butuh pengiriman_detail_id yang sudah punya ID asli, tidak bisa dibuat lebih awal
     * dari itu.
     *
     * qty tiap InvoiceBrandDetail diisi PENUH (= jumlah_dikirim baris itu) -- Pengiriman
     * baru saja dibuat, jadi sisa_belum_ditagih tiap baris pasti masih = jumlah_dikirim
     * seutuhnya (belum pernah ditagih ke invoice manapun sebelumnya), selalu lolos
     * InvoiceBrandDetail::alasanTidakBisaDisimpan().
     *
     * KETERBATASAN YANG DISADARI: kalau Pengiriman ini di-Edit belakangan (baris detail
     * ditambah/diubah), InvoiceBrand yang sudah ke-generate di sini TIDAK ikut
     * disinkronkan ulang secara otomatis -- di luar scope perbaikan ini. Admin bisa
     * menambah baris tagihan tambahan manual lewat "Pilih dari Pengiriman Belum
     * Ditagih" di form Invoice Brand kalau perlu.
     */
    protected function afterCreate(): void
    {
        $pengiriman = $this->record;

        $invoiceBrand = InvoiceBrand::create([
            'brand_id' => $pengiriman->brand_id,
            'pengiriman_id' => $pengiriman->id,
            'tanggal_tagihan' => $pengiriman->tanggal_kirim,
        ]);

        foreach ($pengiriman->details as $detail) {
            $invoiceBrand->detail()->create([
                'pengiriman_detail_id' => $detail->id,
                'qty' => $detail->jumlah_dikirim,
            ]);
        }

        Notification::make()
            ->title('Invoice ' . $invoiceBrand->nomor_tagihan . ' otomatis dibuat untuk pengiriman ini.')
            ->success()
            ->send();
    }
}
