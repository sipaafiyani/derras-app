<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArtikelBahan extends Model
{
    // Deklarasi eksplisit -- lihat catatan di SubkontraktorArtikelHarga::$table. Dibuat
    // sebagai model pivot eksplisit (bukan cuma pivot generik) supaya
    // perkiraan_pemakaian_per_pcs & catatan_perkiraan bisa diakses dengan jelas lewat kode
    // (dipakai langsung oleh TargetProduksi::getEstimasiBahanDibutuhkan()).
    protected $table = 'artikel_bahans';

    protected $fillable = [
        'artikel_id',
        'bahan_id',
        'perkiraan_pemakaian_per_pcs',
        'catatan_perkiraan',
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
