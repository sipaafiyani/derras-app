<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class PembayaranDetail extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'pembayaran_details';

    protected $fillable = [
        'pembayaran_id',
        'invoice_brand_detail_id',
        'invoice_brand_id',
        'qty_dibayar',
        'nominal_dibayar',
    ];

    protected static function booted(): void
    {
        static::creating(function (PembayaranDetail $pembayaranDetail) {
            // Setiap PembayaranDetail WAJIB menyasar SATU target: baris artikel tunggal
            // (invoice_brand_detail_id, alur LAMA) ATAU seluruh invoice (invoice_brand_id,
            // alur BARU) -- tidak boleh dua-duanya kosong atau dua-duanya terisi (pola
            // sama persis dengan Pembayaran::booted() utk invoice_brand_id/tagihan_brand_id).
            if (blank($pembayaranDetail->invoice_brand_detail_id) && blank($pembayaranDetail->invoice_brand_id)) {
                throw new RuntimeException('PembayaranDetail wajib menyasar invoice_brand_detail_id ATAU invoice_brand_id.');
            }

            if (filled($pembayaranDetail->invoice_brand_detail_id) && filled($pembayaranDetail->invoice_brand_id)) {
                throw new RuntimeException('PembayaranDetail tidak boleh menyasar invoice_brand_detail_id DAN invoice_brand_id sekaligus.');
            }

            if (filled($pembayaranDetail->invoice_brand_detail_id)) {
                // Alur LAMA -- per ARTIKEL, TIDAK BERUBAH sama sekali dari sebelumnya.
                // InvoiceBrandDetail::find() dipakai (bukan $pembayaranDetail->invoiceBrandDetail)
                // supaya selalu baca data TERKINI dari DB, bukan instance yang mungkin sudah
                // basi dalam siklus request yang sama -- lihat catatan yang sama di
                // TargetProduksi::updateStatusOtomatis().
                $invoiceBrandDetail = InvoiceBrandDetail::find($pembayaranDetail->invoice_brand_detail_id);

                if (! $invoiceBrandDetail) {
                    throw new RuntimeException('Baris tagihan (invoice_brand_detail) tidak ditemukan.');
                }

                // Backup validasi di level model -- lihat dokblok alasanTidakBisaDisimpan().
                // Kalau closure ->rule() di form Filament entah bagaimana terlewati (mis. data
                // masuk lewat seeder/tinker/API di masa depan yang tidak lewat form), request
                // ini tetap ditolak di sini, bukan lolos membuat data qty_dibayar overpay.
                $alasan = static::alasanTidakBisaDisimpan($invoiceBrandDetail, (int) $pembayaranDetail->qty_dibayar);

                if ($alasan !== null) {
                    throw new RuntimeException($alasan);
                }

                // nominal_dibayar SELALU dihitung otomatis dari qty_dibayar x harga_satuan
                // (snapshot pada InvoiceBrandDetail) -- TIDAK BOLEH diinput manual oleh user,
                // dan immutable setelah baris ini dibuat (tidak pernah di-update ulang).
                $pembayaranDetail->nominal_dibayar = $pembayaranDetail->qty_dibayar * $invoiceBrandDetail->harga_satuan;

                return;
            }

            // Alur BARU -- per INVOICE (dalam batch TagihanBrandRecord), bukan per baris
            // artikel. Tidak ada konsep qty di level ini (1 invoice bisa punya banyak baris
            // artikel dengan qty/harga beda-beda masing-masing) -- nominal_dibayar diisi
            // LANGSUNG oleh caller (bukan diturunkan dari qty x harga seperti alur lama),
            // divalidasi terhadap App\Models\InvoiceBrand::getSisaTagihanAttribute() (sumber
            // kebenaran yang SAMA dipakai validasi overpayment Mode Nominal tingkat invoice).
            $invoiceBrand = InvoiceBrand::find($pembayaranDetail->invoice_brand_id);

            if (! $invoiceBrand) {
                throw new RuntimeException('Tagihan (invoice_brand) tidak ditemukan.');
            }

            if (blank($pembayaranDetail->nominal_dibayar) || (float) $pembayaranDetail->nominal_dibayar <= 0) {
                throw new RuntimeException('nominal_dibayar wajib lebih dari 0 untuk alokasi per-invoice.');
            }

            // qty_dibayar kolom masih NOT NULL di database (tidak diubah -- di luar scope
            // pengecualian additive-only yang sudah disetujui) dan tidak relevan sama sekali
            // di alur per-invoice ini -- diisi 0 eksplisit (pola sama dengan
            // Pembayaran::getTotalQtyAttribute() utk Mode Nominal, "0" berarti "tidak
            // berlaku", bukan bug), bukan dibiarkan kosong dari caller.
            $pembayaranDetail->qty_dibayar = 0;

            if ((float) $pembayaranDetail->nominal_dibayar > $invoiceBrand->sisa_tagihan) {
                throw new RuntimeException(
                    'Melebihi sisa tagihan invoice ' . $invoiceBrand->nomor_tagihan . '. Sisa: Rp '
                    . number_format($invoiceBrand->sisa_tagihan, 0, ',', '.') . '.'
                );
            }
        });
    }

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }

    public function invoiceBrandDetail(): BelongsTo
    {
        return $this->belongsTo(InvoiceBrandDetail::class, 'invoice_brand_detail_id');
    }

    /**
     * Untuk mode per_item BARU (alokasi per-INVOICE dalam TagihanBrandRecord/batch, lihat
     * kolom invoice_brand_id di migration alter_pembayaran_details_add_invoice_brand_id) --
     * BEDA dari invoiceBrandDetail() di atas yang alokasinya per-ARTIKEL (relasi lama,
     * tetap ada & tidak berubah). invoice_brand_detail_id & invoice_brand_id saling
     * eksklusif -- persis SATU yang boleh terisi, dijaga di booted() (creating) di atas.
     */
    public function invoiceBrand(): BelongsTo
    {
        return $this->belongsTo(InvoiceBrand::class);
    }

    /**
     * Validasi bersama dipakai di DUA tempat sekaligus (satu jadi backup yang lain, bukan
     * cuma dekoratif): closure ->rule() di form Filament (lihat
     * App\Filament\Schemas\PembayaranDetailRepeater) untuk pesan error yang ramah SEBELUM
     * submit, dan di model event 'creating' di atas supaya validasi tetap konsisten
     * berlaku meskipun data masuk lewat jalur lain yang tidak lewat form Filament sama
     * sekali.
     *
     * $abaikanId dipakai untuk skenario update baris pembayaran_detail yang sudah ada
     * (kalau nanti dibutuhkan) -- supaya qty_dibayar baris itu sendiri tidak ikut dihitung
     * dobel saat divalidasi ulang. Saat ini PembayaranDetail selalu dibuat baru (create
     * only, immutable), tapi parameter ini disiapkan untuk konsistensi/reuse ke depan.
     *
     * @return string|null Pesan error kalau tidak valid, null kalau aman disimpan.
     */
    public static function alasanTidakBisaDisimpan(
        InvoiceBrandDetail $invoiceBrandDetail,
        int $qtyDibayar,
        ?int $abaikanId = null,
    ): ?string {
        if ($qtyDibayar <= 0) {
            return 'Qty dibayar harus lebih dari 0.';
        }

        $sudahDibayar = (int) static::query()
            ->where('invoice_brand_detail_id', $invoiceBrandDetail->id)
            ->when($abaikanId, fn ($query, $id) => $query->where('id', '!=', $id))
            ->sum('qty_dibayar');

        $sisaQty = $invoiceBrandDetail->qty - $sudahDibayar;

        if ($qtyDibayar > $sisaQty) {
            $namaArtikel = $invoiceBrandDetail->artikelVariant->nama_lengkap;

            return "Melebihi sisa qty yang belum dibayar. Sisa: {$sisaQty} pcs dari artikel {$namaArtikel}.";
        }

        return null;
    }
}
