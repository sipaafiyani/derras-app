<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodePembayaranSubkontraktor extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'periode_pembayaran_subkontraktors';

    protected $fillable = [
        'subkontraktor_id',
        'tanggal_mulai',
        'tanggal_selesai',
        'total_bayar',
        'status',
    ];

    public function subkontraktor(): BelongsTo
    {
        return $this->belongsTo(Subkontraktor::class);
    }
}
