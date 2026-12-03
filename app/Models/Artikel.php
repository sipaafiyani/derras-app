<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Artikel extends Model
{
    // Dideklarasikan eksplisit karena model ini ikut dimodifikasi di perubahan model bisnis
    // ini (lihat catatan wajib $table eksplisit di SubkontraktorArtikelHarga::$table).
    protected $table = 'artikels';

    protected $fillable = [
        'brand_id',
        'nama_artikel',
        'upah_jahit_per_pcs',
        'harga_jual_per_pcs',
        'berlaku_mulai',
        // upah_cutting_per_pcs/upah_sablon_per_pcs -- modul Cutting & Sablon, lihat dokblok
        // migration alter_artikels_add_upah_cutting_sablon. Nullable, tidak semua artikel
        // lewat sablon.
        'upah_cutting_per_pcs',
        'upah_sablon_per_pcs',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * Varian (warna+ukuran) dari artikel ini -- stok/produksi/pengiriman/pesanan dilacak
     * di level varian, bukan lagi langsung di Artikel (lihat ArtikelVariant).
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ArtikelVariant::class);
    }

    public function subkontraktorArtikelHarga(): HasMany
    {
        return $this->hasMany(SubkontraktorArtikelHarga::class);
    }

    public function artikelBahans(): HasMany
    {
        return $this->hasMany(ArtikelBahan::class);
    }

    public function pemakaianBahanHarians(): HasMany
    {
        return $this->hasMany(PemakaianBahanHarian::class);
    }

    /**
     * Buat varian sekaligus untuk artikel ini + satu warna, satu baris untuk SETIAP Ukuran
     * yang ada di master data saat method ini dipanggil (Ukuran::all() -- bukan lagi daftar
     * tetap S/M/L/XL, karena ukuran sekarang master data bebas ditambah admin). Idempoten
     * lewat unique constraint (artikel_id, warna_id, ukuran_id) di artikel_variants --
     * kombinasi yang sudah ada dilewati begitu saja (firstOrCreate), tidak menimbulkan
     * error, supaya method ini aman dipanggil ulang (mis. user menambahkan warna yang sama
     * dua kali).
     *
     * KETERBATASAN YANG DISADARI (bukan bug): method ini cuma jalan saat warna BARU
     * ditambahkan. Kalau admin menambah Ukuran baru ke master data SETELAH artikel ini
     * sudah punya warna-warna lain, warna-warna lama itu TIDAK otomatis dapat varian untuk
     * ukuran baru tersebut -- perlu mekanisme sinkronisasi terpisah kalau ini ternyata
     * dibutuhkan nanti, belum dibuat sekarang.
     *
     * @return Collection<int, ArtikelVariant> Semua varian (satu per Ukuran) untuk warna
     *         ini (baik yang baru dibuat maupun yang sudah ada sebelumnya).
     */
    public function tambahWarna(Warna $warna): Collection
    {
        foreach (Ukuran::all() as $ukuran) {
            ArtikelVariant::query()->firstOrCreate([
                'artikel_id' => $this->id,
                'warna_id' => $warna->id,
                'ukuran_id' => $ukuran->id,
            ]);
        }

        return $this->variants()->where('warna_id', $warna->id)->get();
    }

    /**
     * Buat varian untuk SEMUA kombinasi (cartesian product) dari $warnas x $ukurans yang
     * diberikan -- dipakai saat Artikel baru dibuat lewat form Create (pilih beberapa warna
     * DAN beberapa ukuran sekaligus), beda dari tambahWarna() yang cuma menambah 1 warna
     * baru untuk SEMUA ukuran yang ada di master data. Idempoten lewat firstOrCreate per
     * kombinasi (aman kalau ada kombinasi yang sudah pernah dibuat sebelumnya, tidak
     * menimbulkan error/duplikasi).
     *
     * $warnas BOLEH kosong (artikel "polos" tanpa varian warna, lihat migration
     * alter_artikel_variants_warna_id_nullable) -- kalau kosong, tetap generate 1 varian
     * per Ukuran dengan warna_id NULL, bukan skip total (sebelumnya foreach($warnas)
     * kosong = loop luar tidak jalan sama sekali = TIDAK ADA varian yang ke-generate,
     * meskipun $ukurans terisi).
     *
     * @param  Collection<int, Warna>  $warnas
     * @param  Collection<int, Ukuran>  $ukurans
     * @return Collection<int, ArtikelVariant> Semua varian hasil kombinasi (baik yang baru
     *         dibuat maupun yang sudah ada sebelumnya).
     */
    public function generateVarian(Collection $warnas, Collection $ukurans): Collection
    {
        $variants = collect();

        // [null] (bukan array kosong) kalau tidak ada warna dipilih -- 1 iterasi dengan
        // warna_id null, bukan 0 iterasi. firstOrCreate(['warna_id' => null, ...])
        // otomatis menghasilkan query "WHERE warna_id IS NULL" (Laravel Query Builder
        // mengubah where($kolom, null) jadi whereNull() secara otomatis), jadi tetap
        // null-safe & idempoten sama seperti kombinasi warna_id terisi.
        $warnaIds = $warnas->isNotEmpty() ? $warnas->pluck('id')->all() : [null];

        foreach ($warnaIds as $warnaId) {
            foreach ($ukurans as $ukuran) {
                $variants->push(ArtikelVariant::query()->firstOrCreate([
                    'artikel_id' => $this->id,
                    'warna_id' => $warnaId,
                    'ukuran_id' => $ukuran->id,
                ]));
            }
        }

        return $variants;
    }

    /**
     * Cek apakah artikel ini masih dipakai di tabel lain lewat foreign key artikel_id
     * (langsung) atau lewat varian-nya (artikel_variant_id). Kalau masih, artikel TIDAK
     * BOLEH dihapus -- MySQL akan menolak (foreign key constraint) dan lebih baik dicegah
     * dengan pesan yang jelas di UI daripada dibiarkan jatuh ke error SQL mentah (lihat
     * Brand::alasanTidakBisaDihapus() untuk pola yang sama).
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        $bagianTerpakai = [];

        if ($this->variants()->exists()) {
            $bagianTerpakai[] = 'varian (warna/ukuran)';
        }

        if ($this->subkontraktorArtikelHarga()->exists()) {
            $bagianTerpakai[] = 'harga beli subkontraktor';
        }

        if ($this->artikelBahans()->exists()) {
            $bagianTerpakai[] = 'perkiraan pemakaian bahan';
        }

        if ($this->pemakaianBahanHarians()->exists()) {
            $bagianTerpakai[] = 'pemakaian bahan harian';
        }

        if (empty($bagianTerpakai)) {
            return null;
        }

        return 'Artikel "' . $this->nama_artikel . '" masih punya data ' . implode(', ', $bagianTerpakai)
            . ' terkait, jadi tidak bisa dihapus. Hapus/pindahkan data tersebut dulu.';
    }
}
