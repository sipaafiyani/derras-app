<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modul Cutting & Sablon -- realisasi roll yang BENAR-BENAR dipakai per bahan dalam 1 sesi
 * CuttingHarian (beda dari PesananBahan::jumlah_roll yang cuma alokasi rencana). Inilah
 * sumber keluar baru untuk Bahan::sisa_stok -- lihat Bahan::cuttingHarianBahans().
 */
class CuttingHarianBahan extends Model
{
    protected $table = 'cutting_harian_bahans';

    protected $fillable = [
        'cutting_harian_id',
        'bahan_id',
        'jumlah_roll',
    ];

    public function cuttingHarian(): BelongsTo
    {
        return $this->belongsTo(CuttingHarian::class);
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class);
    }
}
