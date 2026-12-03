<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pegawai extends Model
{
    protected $fillable = [
        'nama',
        'kode_pegawai',
        'no_hp',
        'status',
        // tipe/gaji_mingguan -- lihat dokblok lengkap di migration
        // alter_pegawais_add_tipe_dan_gaji_mingguan. tipe default 'borongan' (lewat kolom
        // DB, bukan di sini) supaya 46 pegawai lama tidak perlu disentuh sama sekali.
        'tipe',
        'gaji_mingguan',
        // role_kerja -- lihat dokblok migration alter_pegawais_add_role_kerja. Beda dari
        // tipe (cara bayar): ini jenis pekerjaan (jahit/cutting/sablon), dipakai modul
        // Cutting & Sablon buat memfilter Select pegawai_id per tahap.
        'role_kerja',
    ];

    public function produksiHarians(): HasMany
    {
        return $this->hasMany(ProduksiHarian::class);
    }

    public function absensiHarians(): HasMany
    {
        return $this->hasMany(AbsensiHarian::class);
    }

    public function kasbonTransaksis(): HasMany
    {
        return $this->hasMany(KasbonTransaksi::class);
    }

    public function catatanGajianHarians(): HasMany
    {
        return $this->hasMany(CatatanGajianHarian::class);
    }

    /**
     * Saldo kasbon SAAT INI pegawai ini -- delegasi ke KasbonTransaksi::saldoPegawai(),
     * satu sumber kebenaran (lihat dokblok di sana), bukan dihitung ulang di sini.
     */
    public function getSaldoKasbonAttribute(): float
    {
        return KasbonTransaksi::saldoPegawai($this->id);
    }

    public function getIsHarianAttribute(): bool
    {
        return $this->tipe === 'harian';
    }

    /**
     * Cek apakah pegawai ini masih dipakai di tabel lain lewat foreign key pegawai_id.
     * Kalau masih, pegawai TIDAK BOLEH dihapus -- MySQL akan menolak (foreign key
     * constraint) dan lebih baik dicegah dengan pesan yang jelas di UI daripada dibiarkan
     * jatuh ke error SQL mentah (lihat Brand::alasanTidakBisaDihapus() untuk pola yang sama).
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        if ($this->produksiHarians()->exists()) {
            return 'Pegawai "' . $this->nama . '" masih punya data produksi harian terkait, jadi tidak bisa'
                . ' dihapus. Hapus/pindahkan data tersebut dulu.';
        }

        if ($this->absensiHarians()->exists() || $this->kasbonTransaksis()->exists() || $this->catatanGajianHarians()->exists()) {
            return 'Pegawai "' . $this->nama . '" masih punya data absensi/kasbon/gajian harian terkait, jadi'
                . ' tidak bisa dihapus. Hapus/pindahkan data tersebut dulu.';
        }

        return null;
    }
}
