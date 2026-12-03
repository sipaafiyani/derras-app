<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PesananDetail extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'pesanan_details';

    protected $fillable = [
        'pesanan_id',
        'artikel_variant_id',
        'jumlah_dipesan',
    ];

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class);
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class, 'artikel_variant_id');
    }

    /**
     * Shortcut ke Artikel (induk) lewat varian -- lihat catatan sama di
     * ProduksiHarian::getArtikelAttribute().
     */
    public function getArtikelAttribute(): Artikel
    {
        return $this->artikelVariant->artikel;
    }

    /**
     * Lacak fulfillment: baris PengirimanDetail mana saja yang dikirim untuk memenuhi
     * detail pesanan ini (satu detail pesanan bisa dipenuhi lewat beberapa kali pengiriman).
     */
    public function pengirimanDetails(): HasMany
    {
        return $this->hasMany(PengirimanDetail::class);
    }

    public function getJumlahTerkirimAttribute(): int
    {
        return (int) $this->pengirimanDetails()->sum('jumlah_dikirim');
    }

    public function getSisaDipesanAttribute(): int
    {
        return (int) $this->jumlah_dipesan - $this->jumlah_terkirim;
    }

    /**
     * Cek apakah baris item pesanan ini masih dipakai lewat pengirimanDetails() (sudah ada
     * pengiriman yang memenuhi baris ini). Kalau masih, baris TIDAK BOLEH dihapus/dikurangi
     * jumlah_dipesan-nya di bawah yang sudah terkirim -- MySQL akan menolak hapus (FK
     * constraint restrict, pengiriman_details.pesanan_detail_id) dan lebih baik dicegah
     * dengan pesan yang jelas di UI (lihat EditPesanan::beforeSave()) daripada dibiarkan
     * jatuh ke error SQL mentah.
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        if ($this->jumlah_terkirim <= 0) {
            return null;
        }

        return 'Baris pesanan untuk "' . $this->artikelVariant->nama_lengkap . '" sudah punya pengiriman terkait'
            . " ({$this->jumlah_terkirim} pcs terkirim), jadi tidak bisa dihapus.";
    }
}
