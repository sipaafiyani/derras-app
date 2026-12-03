<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PembelianBahan extends Model
{
    // Deklarasi eksplisit -- lihat catatan di SubkontraktorArtikelHarga::$table.
    protected $table = 'pembelian_bahans';

    protected $fillable = [
        'bahan_id',
        'tanggal_beli',
        'jumlah',
        'harga_per_satuan',
        'catatan',
    ];

    protected static function booted(): void
    {
        static::creating(function (PembelianBahan $pembelianBahan) {
            $pembelianBahan->subtotal = $pembelianBahan->jumlah * $pembelianBahan->harga_per_satuan;
        });
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class);
    }
}
