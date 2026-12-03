<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bahan extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table
    // (dipakai konsisten untuk semua model baru di project ini).
    protected $table = 'bahans';

    protected $fillable = [
        'nama_bahan',
        'satuan',
        'stok_minimum',
        'catatan',
    ];

    public function pembelianBahans(): HasMany
    {
        return $this->hasMany(PembelianBahan::class);
    }

    public function pemakaianBahanHarians(): HasMany
    {
        return $this->hasMany(PemakaianBahanHarian::class);
    }

    public function artikelBahans(): HasMany
    {
        return $this->hasMany(ArtikelBahan::class);
    }

    /**
     * Modul Cutting & Sablon -- realisasi roll terpakai lewat sesi CuttingHarian. Sumber
     * keluar BARU untuk getSisaStokAttribute() di bawah, di samping
     * pemakaianBahanHarians yang sudah ada. Satuan di sini SELALU roll bulat (beda dari
     * pemakaianBahanHarians yang satuannya ikut Bahan::satuan, bisa meter/kg/dll) --
     * aman dijumlah bareng karena untuk bahan kain yang dipakai modul ini, satuannya
     * memang didefinisikan sebagai roll.
     */
    public function cuttingHarianBahans(): HasMany
    {
        return $this->hasMany(CuttingHarianBahan::class);
    }

    /**
     * Sisa stok = total jumlah yang dibeli dikurangi total jumlah yang sudah dipakai
     * (pemakaian manual + realisasi roll dari Cutting Harian). Pola sama persis dengan
     * Artikel::getSisaStokAttribute() (masuk - keluar).
     */
    public function getSisaStokAttribute(): float
    {
        $totalMasuk = (float) $this->pembelianBahans()->sum('jumlah');
        $totalKeluar = (float) $this->pemakaianBahanHarians()->sum('jumlah_pakai')
            + (float) $this->cuttingHarianBahans()->sum('jumlah_roll');

        return $totalMasuk - $totalKeluar;
    }

    /**
     * True kalau sisa_stok sudah di titik atau di bawah stok_minimum -- dipakai
     * BahanResource untuk badge status "Stok Menipis" di table.
     */
    public function getStokMenipisAttribute(): bool
    {
        return $this->sisa_stok <= (float) $this->stok_minimum;
    }

    /**
     * Cek apakah bahan ini masih dipakai di tabel lain lewat foreign key bahan_id. Kalau
     * masih, bahan TIDAK BOLEH dihapus -- MySQL akan menolak (foreign key constraint) dan
     * lebih baik dicegah dengan pesan yang jelas di UI daripada dibiarkan jatuh ke error SQL
     * mentah (lihat Brand::alasanTidakBisaDihapus() untuk pola yang sama).
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        $bagianTerpakai = [];

        if ($this->pembelianBahans()->exists()) {
            $bagianTerpakai[] = 'pembelian bahan';
        }

        if ($this->pemakaianBahanHarians()->exists()) {
            $bagianTerpakai[] = 'pemakaian bahan harian';
        }

        if ($this->artikelBahans()->exists()) {
            $bagianTerpakai[] = 'perkiraan pemakaian artikel';
        }

        if ($this->cuttingHarianBahans()->exists()) {
            $bagianTerpakai[] = 'pemakaian cutting harian';
        }

        if (empty($bagianTerpakai)) {
            return null;
        }

        return 'Bahan "' . $this->nama_bahan . '" masih punya data ' . implode(', ', $bagianTerpakai)
            . ' terkait, jadi tidak bisa dihapus. Hapus/pindahkan data tersebut dulu.';
    }
}
