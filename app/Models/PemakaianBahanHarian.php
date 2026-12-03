<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PemakaianBahanHarian extends Model
{
    // Deklarasi eksplisit -- lihat catatan di SubkontraktorArtikelHarga::$table.
    protected $table = 'pemakaian_bahan_harians';

    protected $fillable = [
        'artikel_id',
        'bahan_id',
        'tanggal',
        'jumlah_pakai',
        'catatan',
    ];

    public function artikel(): BelongsTo
    {
        return $this->belongsTo(Artikel::class);
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class);
    }
}
