<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Line item per ProduksiEksternal dalam satu InvoiceVendor -- paralel InvoiceBrandDetail.
 * Satu ProduksiEksternal HANYA BOLEH masuk ke SATU InvoiceVendorDetail (dijaga unique
 * constraint di migration + validasi proaktif di bulk action ProduksiEksternalsTable) --
 * TIDAK ADA konsep sisa_belum_ditagih/dicicil-tagih di sini seperti PengirimanDetail, karena
 * satu kiriman vendor cuma ditagih sekali.
 */
class InvoiceVendorDetail extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'invoice_vendor_details';

    protected $fillable = [
        'invoice_vendor_id',
        'produksi_eksternal_id',
        'artikel_variant_id',
        'qty',
        'harga_satuan',
        'subtotal',
    ];

    public function invoiceVendor(): BelongsTo
    {
        return $this->belongsTo(InvoiceVendor::class);
    }

    public function produksiEksternal(): BelongsTo
    {
        return $this->belongsTo(ProduksiEksternal::class);
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class);
    }

    public function pembayaranVendorDetail(): HasMany
    {
        return $this->hasMany(PembayaranVendorDetail::class);
    }

    public function getQtyDibayarAttribute(): int
    {
        return (int) $this->pembayaranVendorDetail()->sum('qty');
    }

    /**
     * Sisa qty yang belum dibayar, tidak boleh negatif -- pola sama dengan
     * InvoiceBrandDetail::getSisaQtyAttribute().
     */
    public function getSisaQtyAttribute(): int
    {
        return max(0, (int) $this->qty - $this->qty_dibayar);
    }

    public function getStatusLunasAttribute(): bool
    {
        return $this->qty_dibayar >= $this->qty;
    }

    /**
     * Cek apakah baris tagihan ini masih dipakai di tabel lain lewat foreign key
     * invoice_vendor_detail_id. Pola sama dengan InvoiceBrandDetail::alasanTidakBisaDihapus().
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        if (! $this->pembayaranVendorDetail()->exists()) {
            return null;
        }

        return 'Baris tagihan untuk "' . $this->artikelVariant->nama_lengkap . '" masih punya data pembayaran'
            . ' terkait, jadi tidak bisa dihapus. Hapus/pindahkan data tersebut dulu.';
    }
}
