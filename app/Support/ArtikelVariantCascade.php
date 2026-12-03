<?php

namespace App\Support;

use App\Models\ArtikelVariant;
use App\Models\Warna;
use Illuminate\Database\Eloquent\Builder;

/**
 * Helper bersama untuk pola Select berjenjang "Artikel -> Warna -> Ukuran" yang dipakai di
 * 4 form berbeda (ProduksiHarianForm, ProduksiEksternalForm, PengirimanForm, TargetProduksiForm)
 * -- diekstrak ke sini SUPAYA penanganan "Tanpa Warna" (warna_id nullable sejak migration
 * alter_artikel_variants_warna_id_nullable) konsisten persis di semua tempat, bukan
 * copy-paste 4x yang gampang divergen/lupa disinkronkan salah satunya.
 *
 * Sentinel string TANPA_WARNA dipakai sebagai "value" semu di dropdown Warna untuk mewakili
 * warna_id NULL -- Select HTML/Livewire butuh value non-null yang bisa dibedakan dari
 * "belum pilih apa-apa" (blank()), jadi tidak bisa pakai null literal sebagai pilihan.
 */
class ArtikelVariantCascade
{
    public const TANPA_WARNA = '__tanpa_warna__';

    /**
     * Opsi dropdown "Warna" (step 2 dari cascade) untuk 1 artikel -- cuma warna yang
     * BENAR-BENAR dipakai artikel ini (lewat artikel_variants), ditambah opsi semu
     * "Tanpa Warna" di awal daftar KALAU artikel ini punya minimal 1 varian dengan
     * warna_id null.
     *
     * @return array<int|string, string>
     */
    public static function opsiWarna(int $artikelId): array
    {
        $opsiWarna = Warna::query()
            ->whereHas('artikelVariants', fn (Builder $query) => $query->where('artikel_id', $artikelId))
            ->orderBy('nama_warna')
            ->pluck('nama_warna', 'id')
            ->all();

        $adaVarianTanpaWarna = ArtikelVariant::query()
            ->where('artikel_id', $artikelId)
            ->whereNull('warna_id')
            ->exists();

        if (! $adaVarianTanpaWarna) {
            return $opsiWarna;
        }

        return [self::TANPA_WARNA => 'Tanpa Warna'] + $opsiWarna;
    }

    /**
     * Query ArtikelVariant untuk 1 artikel + 1 "warna terpilih" dari step 2 di atas --
     * $warnaId bisa berupa ID Warna asli, ATAU sentinel TANPA_WARNA (diterjemahkan jadi
     * whereNull('warna_id')), ATAU null/blank (belum pilih apa-apa, balik query kosong
     * lewat whereRaw('0 = 1') supaya options() di step 3 tetap array kosong tanpa perlu
     * pengecekan blank() terpisah di tiap pemanggil).
     */
    public static function queryVarian(int $artikelId, string|int|null $warnaId): Builder
    {
        $query = ArtikelVariant::query()->where('artikel_id', $artikelId);

        if (blank($warnaId)) {
            return $query->whereRaw('0 = 1');
        }

        if ($warnaId === self::TANPA_WARNA) {
            return $query->whereNull('warna_id');
        }

        return $query->where('warna_id', $warnaId);
    }

    /**
     * Turunkan value awal Select 'warna_filter_id' dari sebuah ArtikelVariant yang sudah
     * tersimpan (dipakai di afterStateHydrated() saat Edit) -- warna_id asli NULL diterjemahkan
     * ke sentinel TANPA_WARNA supaya cocok dengan key yang dihasilkan opsiWarna() di atas
     * (Select tidak akan menampilkan apa pun sebagai "terpilih" kalau value-nya null literal
     * padahal opsinya pakai key string sentinel).
     */
    public static function warnaFilterValueDari(ArtikelVariant $variant): string|int
    {
        return $variant->warna_id ?? self::TANPA_WARNA;
    }
}
