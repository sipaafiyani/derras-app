<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modul Cutting & Sablon, Tahap 4 -- pola sama persis dengan StokOpnameDetail, tanpa
 * harga_satuan/nilai_fisik (lihat dokblok migration create_opname_potongan_details_table).
 */
class OpnamePotonganDetail extends Model
{
    protected $table = 'opname_potongan_details';

    protected $fillable = [
        'opname_potongan_id',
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

    public function opnamePotongan(): BelongsTo
    {
        return $this->belongsTo(OpnamePotongan::class);
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class, 'artikel_variant_id');
    }

    public function penyesuaianPotongans(): HasMany
    {
        return $this->hasMany(PenyesuaianPotongan::class, 'opname_potongan_detail_id');
    }

    /**
     * Selisih "sementara" dihitung live dari stok_fisik yang sedang diisi -- pola sama
     * StokOpnameDetail::getSelisihSementaraAttribute().
     */
    public function getSelisihSementaraAttribute(): ?int
    {
        if ($this->stok_fisik === null) {
            return null;
        }

        return (int) $this->stok_fisik - (int) $this->stok_sistem;
    }
}
