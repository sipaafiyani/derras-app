<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ukuran extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'ukurans';

    protected $fillable = [
        'nama_ukuran',
        'urutan',
    ];

    public function artikelVariants(): HasMany
    {
        return $this->hasMany(ArtikelVariant::class);
    }

    /**
     * Urutan LOGIS (S, M, L, XL, XXL, ...) lewat kolom urutan -- BUKAN alfabetis biasa
     * (yang salah secara makna: "L, M, S, XL"). Baris dengan urutan NULL (ukuran custom
     * yang belum diberi angka urutan) ditaruh PALING AKHIR, diurutkan alfabetis sesama
     * mereka sebagai fallback -- dipakai di SEMUA tempat Ukuran ditampilkan (dropdown
     * Select, kolom gabungan Ukuran di ArtikelsTable, RelationManager varian, dst) supaya
     * konsisten satu sumber kebenaran, bukan tiap tempat nulis ->orderByRaw() sendiri2.
     */
    public function scopeUrut(Builder $query): Builder
    {
        return $query->orderByRaw('urutan IS NULL, urutan ASC, nama_ukuran ASC');
    }

    /**
     * Cek apakah ukuran ini masih dipakai di tabel lain lewat foreign key ukuran_id. Kalau
     * masih, ukuran TIDAK BOLEH dihapus -- MySQL akan menolak (foreign key constraint) dan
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

        return 'Ukuran "' . $this->nama_ukuran . '" masih dipakai oleh varian artikel, jadi tidak bisa dihapus.'
            . ' Hapus/pindahkan varian tersebut dulu.';
    }
}
