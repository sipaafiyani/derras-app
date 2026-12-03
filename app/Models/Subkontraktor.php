<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subkontraktor extends Model
{
    // Deklarasi eksplisit (bukan mengandalkan auto-guess Eloquent) -- lihat catatan di
    // SubkontraktorArtikelHarga::$table soal kenapa ini wajib untuk seluruh model baru.
    protected $table = 'subkontraktors';

    protected $fillable = [
        'nama_konveksi',
        'kontak',
        'alamat',
    ];

    public function produksiEksternals(): HasMany
    {
        return $this->hasMany(ProduksiEksternal::class);
    }

    public function artikelHarga(): HasMany
    {
        return $this->hasMany(SubkontraktorArtikelHarga::class);
    }

    public function periodePembayaranSubkontraktors(): HasMany
    {
        return $this->hasMany(PeriodePembayaranSubkontraktor::class);
    }

    /**
     * Cek apakah subkontraktor ini masih dipakai di tabel lain lewat foreign key
     * subkontraktor_id. Kalau masih, subkontraktor TIDAK BOLEH dihapus -- MySQL akan
     * menolak (foreign key constraint) dan lebih baik dicegah dengan pesan yang jelas di UI
     * daripada dibiarkan jatuh ke error SQL mentah (lihat Brand::alasanTidakBisaDihapus()
     * untuk pola yang sama).
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        $bagianTerpakai = [];

        if ($this->produksiEksternals()->exists()) {
            $bagianTerpakai[] = 'produksi eksternal';
        }

        if ($this->artikelHarga()->exists()) {
            $bagianTerpakai[] = 'harga beli artikel';
        }

        if ($this->periodePembayaranSubkontraktors()->exists()) {
            $bagianTerpakai[] = 'periode pembayaran';
        }

        if (empty($bagianTerpakai)) {
            return null;
        }

        return 'Subkontraktor "' . $this->nama_konveksi . '" masih punya data ' . implode(', ', $bagianTerpakai)
            . ' terkait, jadi tidak bisa dihapus. Hapus/pindahkan data tersebut dulu.';
    }
}
