<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    protected $fillable = [
        'nama_brand',
        'kontak',
    ];

    public function artikels(): HasMany
    {
        return $this->hasMany(Artikel::class);
    }

    public function pengirimans(): HasMany
    {
        return $this->hasMany(Pengiriman::class);
    }

    public function pesanans(): HasMany
    {
        return $this->hasMany(Pesanan::class);
    }

    public function tagihanBrandRecords(): HasMany
    {
        return $this->hasMany(TagihanBrandRecord::class);
    }

    /**
     * Cek apakah brand ini masih dipakai di tabel lain (artikel/pengiriman/pesanan/tagihan)
     * lewat foreign key brand_id. Kalau masih, brand TIDAK BOLEH dihapus -- MySQL akan
     * menolak (foreign key constraint) dan lebih baik dicegah dengan pesan yang jelas di UI
     * daripada dibiarkan jatuh ke error SQL mentah.
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        $bagianTerpakai = [];

        if ($this->artikels()->exists()) {
            $bagianTerpakai[] = 'artikel';
        }

        if ($this->pengirimans()->exists()) {
            $bagianTerpakai[] = 'pengiriman';
        }

        if ($this->pesanans()->exists()) {
            $bagianTerpakai[] = 'pesanan';
        }

        if ($this->tagihanBrandRecords()->exists()) {
            $bagianTerpakai[] = 'tagihan';
        }

        if (empty($bagianTerpakai)) {
            return null;
        }

        return 'Brand "' . $this->nama_brand . '" masih punya data ' . implode(', ', $bagianTerpakai)
            . ' terkait, jadi tidak bisa dihapus. Hapus/pindahkan data tersebut dulu.';
    }
}
