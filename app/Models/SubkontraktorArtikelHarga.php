<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubkontraktorArtikelHarga extends Model
{
    // Auto-guess Eloquent untuk model ini akan salah: Str::plural('SubkontraktorArtikelHarga')
    // menghasilkan 'subkontraktor_artikel_hargas' (nambah -s di kata terakhir), padahal nama
    // tabel migration-nya 'subkontraktor_artikel_harga' (tanpa -s). Makanya wajib eksplisit.
    protected $table = 'subkontraktor_artikel_harga';

    protected $fillable = [
        'subkontraktor_id',
        'artikel_id',
        'harga_beli_per_pcs',
        'berlaku_mulai',
    ];

    public function subkontraktor(): BelongsTo
    {
        return $this->belongsTo(Subkontraktor::class);
    }

    public function artikel(): BelongsTo
    {
        return $this->belongsTo(Artikel::class);
    }

    /**
     * Cek duplikasi kombinasi (subkontraktor_id, artikel_id, berlaku_mulai) -- dipakai KEDUA
     * pintu masuk yang mengelola tabel ini: RelationManager di halaman Vendor (pilih
     * Artikel) MAUPUN di halaman Artikel Barang (pilih Vendor, lihat
     * App\Filament\Resources\Artikels\RelationManagers\HargaVendorRelationManager) --
     * supaya validasinya konsisten dari kedua sisi, bukan cuma tervalidasi dari salah satu
     * pintu saja. Method BARU murni penambahan -- tidak mengubah $fillable/relasi/behavior
     * yang sudah ada di model ini.
     *
     * $abaikanId dipakai saat EDIT baris yang sudah ada, supaya baris itu sendiri tidak
     * dihitung sebagai "duplikat dirinya sendiri".
     *
     * @return string|null Alasan kenapa duplikat, atau null kalau aman disimpan.
     */
    public static function alasanDuplikat(?int $subkontraktorId, ?int $artikelId, ?string $berlakuMulai, ?int $abaikanId = null): ?string
    {
        if (! $subkontraktorId || ! $artikelId || ! $berlakuMulai) {
            return null;
        }

        $sudahAda = static::query()
            ->where('subkontraktor_id', $subkontraktorId)
            ->where('artikel_id', $artikelId)
            ->where('berlaku_mulai', $berlakuMulai)
            ->when($abaikanId, fn ($query, $id) => $query->where('id', '!=', $id))
            ->exists();

        if (! $sudahAda) {
            return null;
        }

        return 'Harga untuk vendor & artikel ini dengan tanggal berlaku yang sama sudah terdaftar sebelumnya, tidak boleh duplikat.';
    }
}
