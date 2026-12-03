<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Alokasi satu PembayaranVendor ke satu baris InvoiceVendorDetail tertentu (Mode Per Item)
 * -- paralel PembayaranDetail (brand). nominal SENGAJA disimpan sebagai snapshot qty x
 * harga_satuan PADA SAAT baris ini dibuat -- immutable setelahnya, sama persis pola
 * PembayaranDetail.
 */
class PembayaranVendorDetail extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'pembayaran_vendor_details';

    protected $fillable = [
        'pembayaran_vendor_id',
        'invoice_vendor_detail_id',
        'qty',
        'nominal',
    ];

    protected static function booted(): void
    {
        static::creating(function (PembayaranVendorDetail $pembayaranVendorDetail) {
            // InvoiceVendorDetail::find() dipakai (bukan relasi) supaya selalu baca data
            // TERKINI dari DB -- pola sama dengan PembayaranDetail::booted().
            $invoiceVendorDetail = InvoiceVendorDetail::find($pembayaranVendorDetail->invoice_vendor_detail_id);

            if (! $invoiceVendorDetail) {
                throw new RuntimeException('Baris tagihan (invoice_vendor_detail) tidak ditemukan.');
            }

            // Backup validasi di level model -- lihat dokblok alasanTidakBisaDisimpan().
            $alasan = static::alasanTidakBisaDisimpan($invoiceVendorDetail, (int) $pembayaranVendorDetail->qty);

            if ($alasan !== null) {
                throw new RuntimeException($alasan);
            }

            // nominal SELALU dihitung otomatis dari qty x harga_satuan (snapshot pada
            // InvoiceVendorDetail) -- TIDAK BOLEH diinput manual, immutable setelahnya.
            $pembayaranVendorDetail->nominal = $pembayaranVendorDetail->qty * $invoiceVendorDetail->harga_satuan;
        });
    }

    public function pembayaranVendor(): BelongsTo
    {
        return $this->belongsTo(PembayaranVendor::class);
    }

    public function invoiceVendorDetail(): BelongsTo
    {
        return $this->belongsTo(InvoiceVendorDetail::class);
    }

    /**
     * Validasi bersama dipakai di DUA tempat sekaligus -- closure ->rule() di form Filament
     * untuk pesan ramah SEBELUM submit, dan di model event 'creating' di atas sebagai backup.
     * Pola sama persis dengan PembayaranDetail::alasanTidakBisaDisimpan().
     *
     * $abaikanId dipakai untuk skenario update ke depan (saat ini selalu dibuat baru,
     * immutable) -- disiapkan untuk konsistensi/reuse, pola sama dengan sibling-nya di
     * brand.
     *
     * @return string|null Pesan error kalau tidak valid, null kalau aman disimpan.
     */
    public static function alasanTidakBisaDisimpan(
        InvoiceVendorDetail $invoiceVendorDetail,
        int $qty,
        ?int $abaikanId = null,
    ): ?string {
        if ($qty <= 0) {
            return 'Qty dibayar harus lebih dari 0.';
        }

        $sudahDibayar = (int) static::query()
            ->where('invoice_vendor_detail_id', $invoiceVendorDetail->id)
            ->when($abaikanId, fn ($query, $id) => $query->where('id', '!=', $id))
            ->sum('qty');

        $sisaQty = $invoiceVendorDetail->qty - $sudahDibayar;

        if ($qty > $sisaQty) {
            $namaArtikel = $invoiceVendorDetail->artikelVariant->nama_lengkap;

            return "Melebihi sisa qty yang belum dibayar. Sisa: {$sisaQty} pcs dari artikel {$namaArtikel}.";
        }

        return null;
    }
}
