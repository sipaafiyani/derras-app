<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StokOpnameDetail extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'stok_opname_details';

    protected $fillable = [
        'stok_opname_id',
        'artikel_variant_id',
        'stok_sistem',
        'stok_fisik',
        'selisih',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'stok_sistem' => 'integer',
            'stok_fisik' => 'integer',
            'selisih' => 'integer',
        ];
    }

    public function stokOpname(): BelongsTo
    {
        return $this->belongsTo(StokOpname::class);
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class, 'artikel_variant_id');
    }

    /**
     * Penyesuaian stok yang di-generate dari baris opname ini (0 atau 1 baris -- dibuat
     * hanya kalau selisih != 0 saat finalisasi).
     */
    public function penyesuaianStoks(): HasMany
    {
        return $this->hasMany(PenyesuaianStok::class, 'stok_opname_detail_id');
    }

    /**
     * Selisih "sementara" yang dihitung live dari stok_fisik yang sedang diisi -- dipakai
     * di tabel detail saat masih draft supaya penghitung langsung lihat ada beda atau
     * tidak, tanpa harus finalisasi dulu. Kolom `selisih` asli baru terisi saat finalisasi.
     */
    public function getSelisihSementaraAttribute(): ?int
    {
        if ($this->stok_fisik === null) {
            return null;
        }

        return (int) $this->stok_fisik - (int) $this->stok_sistem;
    }

    /**
     * Harga jual SAAT INI (Artikel::harga_jual_per_pcs) -- dipakai buat menilai stok hasil
     * opname dalam Rupiah. SENGAJA harga terkini (bukan snapshot historis seperti
     * PengirimanDetail::harga_jual_saat_itu) -- opname menilai stok yang ADA SEKARANG,
     * bukan transaksi di masa lalu, jadi tidak ada "harga saat itu" yang relevan di sini.
     * Satu sumber kebenaran dipakai bareng oleh DetailsRelationManager (tampilan
     * on-screen), StokOpnameForm (placeholder total), dan pdf.stok-opname.blade.php --
     * jangan hitung ulang rumus ini di tempat lain.
     */
    public function getHargaSatuanAttribute(): float
    {
        return (float) ($this->artikelVariant->artikel->harga_jual_per_pcs ?? 0);
    }

    /**
     * Nilai stok HASIL OPNAME (stok_fisik x harga_satuan) -- null kalau baris ini belum
     * dihitung (stok_fisik masih NULL), BUKAN 0 (supaya tidak disalahartikan sebagai "sudah
     * dihitung, nilainya nol").
     */
    public function getNilaiFisikAttribute(): ?float
    {
        if ($this->stok_fisik === null) {
            return null;
        }

        return (float) $this->stok_fisik * $this->harga_satuan;
    }
}
