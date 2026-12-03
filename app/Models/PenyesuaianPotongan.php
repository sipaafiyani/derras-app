<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modul Cutting & Sablon, Tahap 4 -- penyesuaian manual untuk 2 layer stok WIP (Hasil
 * Cutting/Hasil Sablon, dibedakan kolom jenis_stok). Pola SAMA PERSIS dengan PenyesuaianStok
 * (nominal selalu positif, arah ditentukan kolom 'arah') tapi BERDIRI SENDIRI -- tidak
 * terhubung ke PenyesuaianStok/tabel barang jadi manapun.
 */
class PenyesuaianPotongan extends Model
{
    protected $table = 'penyesuaian_potongans';

    protected $fillable = [
        'artikel_variant_id',
        'jenis_stok',
        'opname_potongan_detail_id',
        'tanggal',
        'arah',
        'jumlah_pcs',
        'kategori',
        'catatan',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    /**
     * Kategori untuk penyesuaian MANUAL. "Koreksi Opname" sengaja TIDAK ada di sini --
     * khusus dipasang otomatis oleh OpnamePotongan::selesaikan(), sama seperti
     * PenyesuaianStok::KATEGORI_MASUK/KATEGORI_KELUAR.
     *
     * @var list<string>
     */
    public const KATEGORI_MASUK = [
        'Stok Awal',
        'Lain-lain',
    ];

    /**
     * @var list<string>
     */
    public const KATEGORI_KELUAR = [
        'Potongan Cacat/Reject',
        'Hilang',
        'Lain-lain',
    ];

    public const KATEGORI_OPNAME = 'Koreksi Opname';

    /**
     * @var list<string>
     */
    public const JENIS_STOK = [
        'hasil_cutting' => 'Hasil Cutting',
        'hasil_sablon' => 'Hasil Sablon',
    ];

    protected static function booted(): void
    {
        static::creating(function (PenyesuaianPotongan $penyesuaian) {
            if ($penyesuaian->user_id === null && auth()->check()) {
                $penyesuaian->user_id = auth()->id();
            }
        });
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class, 'artikel_variant_id');
    }

    public function opnamePotonganDetail(): BelongsTo
    {
        return $this->belongsTo(OpnamePotonganDetail::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * True kalau baris ini di-generate otomatis oleh stok opname (bukan input manual) --
     * read-only di resource, pola sama PenyesuaianStok::getDihasilkanOpnameAttribute().
     */
    public function getDihasilkanOpnameAttribute(): bool
    {
        return $this->opname_potongan_detail_id !== null;
    }
}
