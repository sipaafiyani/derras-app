<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modul Cutting & Sablon -- header 1 sesi Cutting Harian. SELALU berdasarkan 1 Pesanan
 * (PO), relasinya 1:1 (lihat unique pesanan_id di migration) karena 1 PO cuma dipotong
 * SEKALI, tuntas sekaligus -- bukan dicicil beberapa sesi seperti ProduksiHarian.
 *
 * Bahan yang dipakai & hasil potong per ukuran ada di 2 tabel detail terpisah
 * (cuttingHarianBahans/cuttingHarianDetails), bukan di sini -- supaya 1 sesi bisa
 * mencakup >1 bahan (warna kombinasi) dan >1 ukuran sekaligus.
 */
class CuttingHarian extends Model
{
    protected $table = 'cutting_harians';

    protected $fillable = [
        'pegawai_id',
        'pesanan_id',
        'tanggal',
        'upah_per_pcs_saat_itu',
        'subtotal',
        'catatan',
    ];

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class);
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class);
    }

    public function bahans(): HasMany
    {
        return $this->hasMany(CuttingHarianBahan::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(CuttingHarianDetail::class);
    }

    /**
     * Total pcs hasil sesi ini, dijumlah dari seluruh baris cuttingHarianDetails --
     * dipakai hitung subtotal upah (total pcs x upah_cutting_per_pcs artikel terkait).
     */
    public function getTotalPcsAttribute(): int
    {
        return (int) $this->details()->sum('jumlah_pcs');
    }
}
