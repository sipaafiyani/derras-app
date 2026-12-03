<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProduksiHarian extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    // Nama tabel ("produksi_harians") kebetulan sudah cocok dengan hasil pluralization
    // default Eloquent, jadi tidak pernah ketahuan masalahnya -- tetap dideklarasikan
    // eksplisit sesuai konvensi project ini, bukan mengandalkan kebetulan itu terus.
    protected $table = 'produksi_harians';

    protected $fillable = [
        'pegawai_id',
        'artikel_variant_id',
        'target_produksi_id',
        'pesanan_id',
        'tanggal',
        'jumlah_pcs',
    ];

    protected static function booted(): void
    {
        static::creating(function (ProduksiHarian $produksiHarian) {
            // Harga (upah_jahit_per_pcs) tetap di level Artikel, sama untuk semua varian --
            // diambil lewat artikel milik varian ini, bukan langsung dari varian.
            $upahPerPcs = $produksiHarian->artikelVariant->artikel->upah_jahit_per_pcs;

            $produksiHarian->upah_per_pcs_saat_itu = $upahPerPcs;
            $produksiHarian->subtotal = $produksiHarian->jumlah_pcs * $upahPerPcs;
        });

        // TargetProduksi tidak tahu kapan ada produksi baru/berubah/hilang yang menunjuk
        // ke dirinya -- listener-nya harus di sini (dan di ProduksiEksternal), bukan di
        // TargetProduksi. Lihat catatan lengkap di TargetProduksi::updateStatusOtomatis().
        static::created(function (ProduksiHarian $produksiHarian) {
            // TargetProduksi::find() dipakai (bukan $produksiHarian->targetProduksi) supaya
            // selalu query fresh -- lihat catatan kenapa di listener 'updated' di bawah.
            if ($produksiHarian->target_produksi_id) {
                TargetProduksi::find($produksiHarian->target_produksi_id)?->updateStatusOtomatis();
            }
        });

        static::updated(function (ProduksiHarian $produksiHarian) {
            // target_produksi_id berubah (mis. dipindah dari Target A ke Target B): Target A
            // kehilangan kontribusi ini dan perlu dievaluasi ulang juga, bukan cuma Target B.
            if ($produksiHarian->wasChanged('target_produksi_id')) {
                $targetLamaId = $produksiHarian->getOriginal('target_produksi_id');

                if ($targetLamaId) {
                    TargetProduksi::find($targetLamaId)?->updateStatusOtomatis();
                }
            }

            // Target saat ini (baru dipindah ke sini, atau tetap sama tapi jumlah_pcs-nya
            // berubah) perlu dievaluasi ulang juga. Pakai TargetProduksi::find() (bukan
            // relasi $produksiHarian->targetProduksi) -- kalau target_produksi_id baru saja
            // diakses/di-load sebelum update() ini (mis. lewat listener 'created' di atas
            // saat record ini pertama dibuat), Eloquent men-cache relasi itu ke TargetProduksi
            // LAMA di $produksiHarian->relations dan tidak otomatis tahu foreign key-nya
            // sudah berubah -- $produksiHarian->targetProduksi bisa balik ke instance basi.
            // find() selalu query ulang dari foreign key TERKINI, jadi bebas dari jebakan itu.
            if (
                $produksiHarian->target_produksi_id
                && ($produksiHarian->wasChanged('target_produksi_id') || $produksiHarian->wasChanged('jumlah_pcs'))
            ) {
                TargetProduksi::find($produksiHarian->target_produksi_id)?->updateStatusOtomatis();
            }
        });

        static::deleted(function (ProduksiHarian $produksiHarian) {
            // delete() hanya menghapus baris di DB, atribut model di memori (termasuk
            // target_produksi_id) tetap utuh -- aman diakses langsung dari $produksiHarian
            // di sini tanpa perlu menyimpannya lebih dulu di event 'deleting'.
            if ($produksiHarian->target_produksi_id) {
                TargetProduksi::find($produksiHarian->target_produksi_id)?->updateStatusOtomatis();
            }
        });
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class);
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class, 'artikel_variant_id');
    }

    /**
     * Shortcut ke Artikel (induk) lewat varian -- harga (upah_jahit_per_pcs) tetap di
     * level Artikel, jadi kode yang cuma butuh info artikel tidak perlu menembus dua
     * relasi setiap kali.
     */
    public function getArtikelAttribute(): Artikel
    {
        return $this->artikelVariant->artikel;
    }

    public function targetProduksi(): BelongsTo
    {
        return $this->belongsTo(TargetProduksi::class);
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class);
    }
}
