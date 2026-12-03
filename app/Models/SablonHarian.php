<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modul Cutting & Sablon -- per ArtikelVariant langsung (beda dari CuttingHarian yang
 * berbasis PO), karena di tahap ini stok sudah terpecah per ukuran. Mengurangi Stok Hasil
 * Cutting, menambah Stok Hasil Sablon -- lihat ArtikelVariant::getSisaStokHasilCuttingAttribute()/
 * getSisaStokHasilSablonAttribute() untuk rumus lengkapnya.
 */
class SablonHarian extends Model
{
    protected $table = 'sablon_harians';

    protected $fillable = [
        'pegawai_id',
        'artikel_variant_id',
        'tanggal',
        'jumlah_pcs',
        'catatan',
    ];

    protected static function booted(): void
    {
        // Pola sama persis dengan ProduksiHarian::booted() -- upah_sablon_per_pcs tetap di
        // level Artikel (sama untuk semua varian), diambil lewat varian ini, snapshot
        // supaya perubahan tarif di masa depan tidak ikut mengubah riwayat yang sudah terjadi.
        static::creating(function (SablonHarian $sablonHarian) {
            $upahPerPcs = (float) ($sablonHarian->artikelVariant->artikel->upah_sablon_per_pcs ?? 0);

            $sablonHarian->upah_per_pcs_saat_itu = $upahPerPcs;
            $sablonHarian->subtotal = $sablonHarian->jumlah_pcs * $upahPerPcs;
        });
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class);
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class, 'artikel_variant_id');
    }
}
