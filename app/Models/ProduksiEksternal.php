<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use RuntimeException;

class ProduksiEksternal extends Model
{
    // Deklarasi eksplisit -- lihat catatan di SubkontraktorArtikelHarga::$table.
    protected $table = 'produksi_eksternals';

    protected $fillable = [
        'subkontraktor_id',
        'artikel_variant_id',
        'target_produksi_id',
        'pesanan_id',
        'tanggal',
        'jumlah_pcs',
    ];

    protected static function booted(): void
    {
        static::creating(function (ProduksiEksternal $produksiEksternal) {
            // Harga beli (SubkontraktorArtikelHarga) tetap terdaftar per Artikel (bukan per
            // varian) -- diambil lewat artikel_id milik varian ini.
            $hargaBeli = SubkontraktorArtikelHarga::query()
                ->where('subkontraktor_id', $produksiEksternal->subkontraktor_id)
                ->where('artikel_id', $produksiEksternal->artikelVariant->artikel_id)
                ->orderByDesc('berlaku_mulai')
                ->orderByDesc('id')
                ->first();

            if (! $hargaBeli) {
                throw new RuntimeException(
                    'Belum ada harga beli (SubkontraktorArtikelHarga) yang terdaftar untuk kombinasi subkontraktor & artikel ini.'
                );
            }

            $produksiEksternal->harga_beli_per_pcs_saat_itu = $hargaBeli->harga_beli_per_pcs;
            $produksiEksternal->subtotal = $produksiEksternal->jumlah_pcs * $hargaBeli->harga_beli_per_pcs;
        });

        // Lihat catatan lengkap untuk ketiga listener di bawah di ProduksiHarian::booted().
        static::created(function (ProduksiEksternal $produksiEksternal) {
            if ($produksiEksternal->target_produksi_id) {
                TargetProduksi::find($produksiEksternal->target_produksi_id)?->updateStatusOtomatis();
            }
        });

        static::updated(function (ProduksiEksternal $produksiEksternal) {
            if ($produksiEksternal->wasChanged('target_produksi_id')) {
                $targetLamaId = $produksiEksternal->getOriginal('target_produksi_id');

                if ($targetLamaId) {
                    TargetProduksi::find($targetLamaId)?->updateStatusOtomatis();
                }
            }

            // TargetProduksi::find() dipakai (bukan relasi $produksiEksternal->targetProduksi)
            // supaya selalu query fresh dan bebas dari jebakan cache relasi basi -- lihat
            // penjelasan lengkap di listener 'updated' pada ProduksiHarian::booted().
            if (
                $produksiEksternal->target_produksi_id
                && ($produksiEksternal->wasChanged('target_produksi_id') || $produksiEksternal->wasChanged('jumlah_pcs'))
            ) {
                TargetProduksi::find($produksiEksternal->target_produksi_id)?->updateStatusOtomatis();
            }
        });

        static::deleted(function (ProduksiEksternal $produksiEksternal) {
            if ($produksiEksternal->target_produksi_id) {
                TargetProduksi::find($produksiEksternal->target_produksi_id)?->updateStatusOtomatis();
            }
        });
    }

    public function subkontraktor(): BelongsTo
    {
        return $this->belongsTo(Subkontraktor::class);
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class, 'artikel_variant_id');
    }

    /**
     * Shortcut ke Artikel (induk) lewat varian -- lihat catatan sama di
     * ProduksiHarian::getArtikelAttribute().
     */
    public function getArtikelAttribute(): Artikel
    {
        return $this->artikelVariant->artikel;
    }

    public function targetProduksi(): BelongsTo
    {
        return $this->belongsTo(TargetProduksi::class);
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class);
    }

    /**
     * PENAMBAHAN BARU untuk sistem InvoiceVendor -- HasOne (bukan HasMany) karena satu
     * ProduksiEksternal HANYA BOLEH masuk ke SATU InvoiceVendorDetail (dijaga unique
     * constraint di migration create_invoice_vendor_details_table) -- tidak seperti
     * PengirimanDetail::invoiceBrandDetails() yang HasMany (satu pengiriman_detail boleh
     * dicicil ke beberapa InvoiceBrandDetail lintas invoice).
     */
    public function invoiceVendorDetail(): HasOne
    {
        return $this->hasOne(InvoiceVendorDetail::class);
    }

    /**
     * PENAMBAHAN BARU -- dipakai bulk action "Buat Surat Jalan & Invoice" di
     * ProduksiEksternalsTable untuk menyaring baris yang masih boleh dipilih (belum pernah
     * ditagih lewat InvoiceVendor manapun).
     */
    public function getSudahDitagihAttribute(): bool
    {
        return $this->invoiceVendorDetail()->exists();
    }
}
