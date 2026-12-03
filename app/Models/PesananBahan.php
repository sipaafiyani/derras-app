<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modul Cutting & Sablon -- daftar bahan (roll kain) yang dipakai 1 Pesanan (PO), BISA
 * LEBIH DARI 1 baris per PO (kasus warna kombinasi, mis. Hitam untuk Badan + Abu untuk
 * Lengan dalam 1 produk yang sama). jumlah_roll = alokasi RENCANA per bahan (boleh tidak
 * rata antar bahan), total-nya divalidasi di form supaya tidak melebihi
 * Pesanan::jumlah_roll -- lihat PesananBahan::totalJumlahRollUntuk().
 */
class PesananBahan extends Model
{
    protected $table = 'pesanan_bahans';

    protected $fillable = [
        'pesanan_id',
        'bahan_id',
        'jumlah_roll',
    ];

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class);
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class);
    }
}
