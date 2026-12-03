<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modul Cutting & Sablon -- hasil potong per ArtikelVariant (ukuran) untuk 1 sesi
 * CuttingHarian. jumlah_pcs diisi MANUAL oleh operator (bukan dihitung dari jumlah roll
 * atau rasio apa pun -- lihat dokblok lengkap di migration create_cutting_harian_details_table
 * kenapa konsep "pcs per roll" dibuang). Ini sumber "Stok Hasil Cutting" (dihitung, bukan
 * kolom tersimpan -- rumus lengkap menyusul di Tahap 4/modul Sablon).
 */
class CuttingHarianDetail extends Model
{
    protected $table = 'cutting_harian_details';

    protected $fillable = [
        'cutting_harian_id',
        'artikel_variant_id',
        'jumlah_pcs',
    ];

    public function cuttingHarian(): BelongsTo
    {
        return $this->belongsTo(CuttingHarian::class);
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class);
    }
}
