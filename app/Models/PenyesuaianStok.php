<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenyesuaianStok extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'penyesuaian_stoks';

    protected $fillable = [
        'artikel_variant_id',
        'stok_opname_detail_id',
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
     * Kategori untuk penyesuaian MANUAL (diinput lewat resource). "Koreksi Opname" sengaja
     * TIDAK ada di sini -- kategori itu khusus dipasang otomatis oleh
     * StokOpname::selesaikan() dan tidak boleh dipilih manual.
     *
     * @var list<string>
     */
    public const KATEGORI_MASUK = [
        'Stok Awal',
        'Retur dari Brand',
        'Lain-lain',
    ];

    /**
     * @var list<string>
     */
    public const KATEGORI_KELUAR = [
        'Barang Rusak/Reject',
        'Sampel',
        'Hilang',
        'Lain-lain',
    ];

    public const KATEGORI_OPNAME = 'Koreksi Opname';

    protected static function booted(): void
    {
        static::creating(function (PenyesuaianStok $penyesuaian) {
            // Jejak audit: siapa yang input. Tetap nullable -- baris yang dibuat lewat
            // seeder/console (tanpa user login) boleh kosong.
            if ($penyesuaian->user_id === null && auth()->check()) {
                $penyesuaian->user_id = auth()->id();
            }
        });
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class, 'artikel_variant_id');
    }

    public function stokOpnameDetail(): BelongsTo
    {
        return $this->belongsTo(StokOpnameDetail::class, 'stok_opname_detail_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Shortcut ke Artikel induk lewat varian -- pola sama dengan
     * ProduksiHarian::getArtikelAttribute().
     */
    public function getArtikelAttribute(): Artikel
    {
        return $this->artikelVariant->artikel;
    }

    /**
     * True kalau baris ini di-generate otomatis oleh stok opname (bukan input manual).
     * Baris seperti ini read-only di resource Penyesuaian Stok.
     */
    public function getDihasilkanOpnameAttribute(): bool
    {
        return $this->stok_opname_detail_id !== null;
    }
}
