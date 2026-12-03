<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warna extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'warnas';

    protected $fillable = [
        'nama_warna',
    ];

    public function artikelVariants(): HasMany
    {
        return $this->hasMany(ArtikelVariant::class);
    }

    /**
     * Cek apakah warna ini masih dipakai di tabel lain lewat foreign key warna_id. Kalau
     * masih, warna TIDAK BOLEH dihapus -- MySQL akan menolak (foreign key constraint) dan
     * lebih baik dicegah dengan pesan yang jelas di UI daripada dibiarkan jatuh ke error SQL
     * mentah (lihat Brand::alasanTidakBisaDihapus() untuk pola yang sama).
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        if (! $this->artikelVariants()->exists()) {
            return null;
        }

        return 'Warna "' . $this->nama_warna . '" masih dipakai oleh varian artikel, jadi tidak bisa dihapus.'
            . ' Hapus/pindahkan varian tersebut dulu.';
    }
}
