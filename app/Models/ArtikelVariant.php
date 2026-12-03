<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class ArtikelVariant extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'artikel_variants';

    protected $fillable = [
        'artikel_id',
        'warna_id',
        'ukuran_id',
    ];

    protected static function booted(): void
    {
        // warna_id nullable sejak migration alter_artikel_variants_warna_id_nullable
        // (artikel "polos" tanpa varian warna) -- unique index database
        // (artikel_id, warna_id, ukuran_id) TIDAK bisa diandalkan sendirian utk kasus
        // warna_id NULL (MySQL memperlakukan tiap NULL sebagai nilai berbeda di unique
        // index, jadi 2 baris artikel_id+ukuran_id sama dengan warna_id NULL keduanya
        // lolos sebagai "tidak duplikat" oleh DB). Guard eksplisit di sini jadi lapisan
        // pertahanan tambahan yang benar-benar null-safe, dijalankan di SEMUA jalur
        // create (termasuk firstOrCreate() yang dipakai Artikel::tambahWarna()/
        // generateVarian() -- tidak masalah, firstOrCreate() sendiri sudah memastikan
        // baris belum ada sebelum create() dipanggil, jadi guard ini normalnya tidak
        // pernah nyala di jalur itu, cuma jaring pengaman kalau ada jalur lain di masa
        // depan yang create() langsung tanpa firstOrCreate()).
        static::creating(function (ArtikelVariant $variant) {
            $alasan = static::alasanDuplikat($variant->artikel_id, $variant->warna_id, $variant->ukuran_id);

            if ($alasan !== null) {
                throw new RuntimeException($alasan);
            }
        });

        static::updating(function (ArtikelVariant $variant) {
            $alasan = static::alasanDuplikat($variant->artikel_id, $variant->warna_id, $variant->ukuran_id, $variant->id);

            if ($alasan !== null) {
                throw new RuntimeException($alasan);
            }
        });
    }

    /**
     * Cek duplikasi kombinasi (artikel_id, warna_id, ukuran_id) SECARA EKSPLISIT --
     * termasuk kasus warna_id NULL yang tidak dicegah unique index database standar
     * (lihat dokblok booted() di atas). $abaikanId dipakai saat update baris yang sudah
     * ada, supaya baris itu sendiri tidak dihitung sebagai "duplikat dirinya sendiri".
     *
     * @return string|null Alasan kenapa duplikat, atau null kalau aman (belum ada duplikat).
     */
    public static function alasanDuplikat(?int $artikelId, ?int $warnaId, ?int $ukuranId, ?int $abaikanId = null): ?string
    {
        if (! $artikelId || ! $ukuranId) {
            return null;
        }

        $sudahAda = static::query()
            ->where('artikel_id', $artikelId)
            ->where('ukuran_id', $ukuranId)
            ->when(
                $warnaId === null,
                fn ($query) => $query->whereNull('warna_id'),
                fn ($query) => $query->where('warna_id', $warnaId),
            )
            ->when($abaikanId, fn ($query, $id) => $query->where('id', '!=', $id))
            ->exists();

        if (! $sudahAda) {
            return null;
        }

        $labelWarna = $warnaId ? (Warna::find($warnaId)?->nama_warna ?? '(warna tidak ditemukan)') : 'Tanpa Warna';
        $labelUkuran = Ukuran::find($ukuranId)?->nama_ukuran ?? '(ukuran tidak ditemukan)';

        return "Varian dengan kombinasi warna \"{$labelWarna}\" & ukuran \"{$labelUkuran}\" untuk artikel ini sudah ada, tidak boleh duplikat.";
    }

    public function artikel(): BelongsTo
    {
        return $this->belongsTo(Artikel::class);
    }

    public function warna(): BelongsTo
    {
        return $this->belongsTo(Warna::class);
    }

    public function ukuran(): BelongsTo
    {
        return $this->belongsTo(Ukuran::class);
    }

    public function produksiHarians(): HasMany
    {
        return $this->hasMany(ProduksiHarian::class, 'artikel_variant_id');
    }

    public function produksiEksternals(): HasMany
    {
        return $this->hasMany(ProduksiEksternal::class, 'artikel_variant_id');
    }

    public function pengirimanDetails(): HasMany
    {
        return $this->hasMany(PengirimanDetail::class, 'artikel_variant_id');
    }

    public function pesananDetails(): HasMany
    {
        return $this->hasMany(PesananDetail::class, 'artikel_variant_id');
    }

    public function penyesuaianStoks(): HasMany
    {
        return $this->hasMany(PenyesuaianStok::class, 'artikel_variant_id');
    }

    public function stokOpnameDetails(): HasMany
    {
        return $this->hasMany(StokOpnameDetail::class, 'artikel_variant_id');
    }

    public function targetProduksis(): HasMany
    {
        return $this->hasMany(TargetProduksi::class, 'artikel_variant_id');
    }

    /**
     * Modul Cutting & Sablon -- hasil potong per sesi CuttingHarian untuk varian ini.
     * Sumber "Stok Hasil Cutting" -- rumus lengkapnya (dikurangi sablon/jahit) menyusul
     * di Tahap 3/4 begitu SablonHarian ada.
     */
    public function cuttingHarianDetails(): HasMany
    {
        return $this->hasMany(CuttingHarianDetail::class, 'artikel_variant_id');
    }

    /**
     * Modul Cutting & Sablon -- sesi SablonHarian untuk varian ini. Mengurangi Stok Hasil
     * Cutting, menambah Stok Hasil Sablon -- lihat getSisaStokHasilCuttingAttribute()/
     * getSisaStokHasilSablonAttribute() di bawah.
     */
    public function sablonHarians(): HasMany
    {
        return $this->hasMany(SablonHarian::class, 'artikel_variant_id');
    }

    /**
     * Modul Cutting & Sablon, Tahap 4 -- penyesuaian manual (atau hasil OpnamePotongan)
     * untuk salah satu dari 2 layer stok WIP, dibedakan kolom jenis_stok. Lihat
     * PenyesuaianPotongan.
     */
    public function penyesuaianPotongans(): HasMany
    {
        return $this->hasMany(PenyesuaianPotongan::class, 'artikel_variant_id');
    }

    /**
     * Modul Cutting & Sablon -- SATU sumber kebenaran untuk 2 stok WIP, pola sama seperti
     * scopeWithSisaStok() (withSum tanpa N+1). Dipakai bareng oleh
     * getSisaStokHasilCuttingAttribute()/getSisaStokHasilSablonAttribute() di bawah,
     * halaman monitoring "Stok Bahan Potongan", dan OpnamePotongan::generateDetail().
     *
     * Alias kolom: stok_masuk_cutting, stok_sablon (dipakai 2 makna: keluar dari cutting
     * SEKALIGUS masuk ke sablon -- 1 angka withSum cukup), stok_potongan_cutting_masuk_manual/
     * stok_potongan_cutting_keluar_manual/stok_potongan_sablon_masuk_manual/
     * stok_potongan_sablon_keluar_manual (dari PenyesuaianPotongan, difilter jenis_stok+arah).
     *
     * BELUM termasuk pengurangan dari Produksi Harian (Tahap 5 -- integrasi ke Jahit belum
     * dikerjakan) -- begitu itu ada, subquery tambahan menyusul di sini, BUKAN rumus baru
     * di tempat lain.
     */
    public function scopeWithStokPotongan(Builder $query): Builder
    {
        return $query
            ->withSum('cuttingHarianDetails as stok_masuk_cutting', 'jumlah_pcs')
            ->withSum('sablonHarians as stok_sablon', 'jumlah_pcs')
            ->withSum(
                ['penyesuaianPotongans as stok_potongan_cutting_masuk_manual' => fn (Builder $q) => $q
                    ->where('jenis_stok', 'hasil_cutting')->where('arah', 'masuk')],
                'jumlah_pcs',
            )
            ->withSum(
                ['penyesuaianPotongans as stok_potongan_cutting_keluar_manual' => fn (Builder $q) => $q
                    ->where('jenis_stok', 'hasil_cutting')->where('arah', 'keluar')],
                'jumlah_pcs',
            )
            ->withSum(
                ['penyesuaianPotongans as stok_potongan_sablon_masuk_manual' => fn (Builder $q) => $q
                    ->where('jenis_stok', 'hasil_sablon')->where('arah', 'masuk')],
                'jumlah_pcs',
            )
            ->withSum(
                ['penyesuaianPotongans as stok_potongan_sablon_keluar_manual' => fn (Builder $q) => $q
                    ->where('jenis_stok', 'hasil_sablon')->where('arah', 'keluar')],
                'jumlah_pcs',
            );
    }

    /**
     * Rumus tunggal Stok Hasil Cutting dari hasil scopeWithStokPotongan(). $record boleh
     * berupa ArtikelVariant atau objek/row apa pun yang punya properti alias di atas.
     */
    public static function hitungSisaStokHasilCuttingDari(object $record): int
    {
        return (int) ($record->stok_masuk_cutting ?? 0)
            - (int) ($record->stok_sablon ?? 0)
            + (int) ($record->stok_potongan_cutting_masuk_manual ?? 0)
            - (int) ($record->stok_potongan_cutting_keluar_manual ?? 0);
    }

    /**
     * Rumus tunggal Stok Hasil Sablon dari hasil scopeWithStokPotongan().
     */
    public static function hitungSisaStokHasilSablonDari(object $record): int
    {
        return (int) ($record->stok_sablon ?? 0)
            + (int) ($record->stok_potongan_sablon_masuk_manual ?? 0)
            - (int) ($record->stok_potongan_sablon_keluar_manual ?? 0);
    }

    /**
     * Stok Hasil Cutting = hasil potong (cutting_harian_details) dikurangi yang sudah
     * disablon (sablon_harians) -- khusus varian ini saja.
     */
    public function getSisaStokHasilCuttingAttribute(): int
    {
        $record = static::query()->whereKey($this->getKey())->withStokPotongan()->first();

        return $record ? static::hitungSisaStokHasilCuttingDari($record) : 0;
    }

    /**
     * Stok Hasil Sablon = total yang sudah disablon (sablon_harians) -- khusus varian ini
     * saja. Pengurangan ke Jahit menyusul Tahap 5.
     */
    public function getSisaStokHasilSablonAttribute(): int
    {
        $record = static::query()->whereKey($this->getKey())->withStokPotongan()->first();

        return $record ? static::hitungSisaStokHasilSablonDari($record) : 0;
    }

    /**
     * SATU sumber kebenaran untuk komponen sisa stok: menempelkan 5 subquery agregat
     * (withSum) ke query ArtikelVariant tanpa N+1. Dipakai bareng oleh:
     * - getSisaStokAttribute() di bawah (versi 1 record)
     * - App\Filament\Pages\StokArtikel (tabel + total)
     * - App\Filament\Pages\KartuStok / StokOpname::generateDetail()
     *
     * Alias kolom hasil: stok_dari_pegawai, stok_dari_subkontraktor, stok_masuk_manual,
     * stok_sudah_dikirim, stok_keluar_manual. Rumus penggabungannya ada di
     * hitungSisaStokDari() -- JANGAN tulis ulang rumus itu di tempat lain.
     */
    public function scopeWithSisaStok(Builder $query): Builder
    {
        return $query
            ->withSum('produksiHarians as stok_dari_pegawai', 'jumlah_pcs')
            ->withSum('produksiEksternals as stok_dari_subkontraktor', 'jumlah_pcs')
            ->withSum('pengirimanDetails as stok_sudah_dikirim', 'jumlah_dikirim')
            ->withSum(
                ['penyesuaianStoks as stok_masuk_manual' => fn (Builder $q) => $q->where('arah', 'masuk')],
                'jumlah_pcs',
            )
            ->withSum(
                ['penyesuaianStoks as stok_keluar_manual' => fn (Builder $q) => $q->where('arah', 'keluar')],
                'jumlah_pcs',
            );
    }

    /**
     * Rumus tunggal sisa stok dari hasil scopeWithSisaStok(). $record boleh berupa
     * ArtikelVariant atau objek/row apa pun yang punya properti alias di atas.
     */
    public static function hitungSisaStokDari(object $record): int
    {
        return (int) ($record->stok_dari_pegawai ?? 0)
            + (int) ($record->stok_dari_subkontraktor ?? 0)
            + (int) ($record->stok_masuk_manual ?? 0)
            - (int) ($record->stok_sudah_dikirim ?? 0)
            - (int) ($record->stok_keluar_manual ?? 0);
    }

    /**
     * Sisa stok = pcs masuk (produksi pegawai + produksi subkontraktor + penyesuaian
     * masuk manual) dikurangi pcs keluar (pengiriman + penyesuaian keluar manual) --
     * SEMUA khusus untuk varian (warna+ukuran) ini saja.
     *
     * Dihitung lewat 1 query ber-subquery (scopeWithSisaStok) supaya rumusnya tidak
     * tercecer di banyak tempat -- lihat catatan di scopeWithSisaStok().
     */
    public function getSisaStokAttribute(): int
    {
        $record = static::query()->whereKey($this->getKey())->withSisaStok()->first();

        return $record ? static::hitungSisaStokDari($record) : 0;
    }

    /**
     * Nama lengkap yang menyertakan artikel + warna + ukuran, dipakai di label
     * dropdown/tabel di mana pun varian ini perlu ditampilkan tanpa ambigu.
     * Format: "{nama_artikel} - {warna} - {ukuran}", mis. "Bomber Hitam - Merah - M".
     *
     * warna_id nullable (artikel "polos" tanpa varian warna) -- bagian "{warna} - " di
     * tengah dilewati SELURUHNYA kalau warna null, bukan disisakan jadi spasi/strip
     * kosong ganda ("Boman -  - M"). Hasilnya "Boman - M".
     */
    public function getNamaLengkapAttribute(): string
    {
        $bagian = array_filter([
            $this->artikel->nama_artikel,
            $this->warna?->nama_warna,
            $this->ukuran->nama_ukuran,
        ], fn (?string $b): bool => filled($b));

        return implode(' - ', $bagian);
    }

    /**
     * Cek apakah varian ini masih dipakai di tabel lain lewat foreign key
     * artikel_variant_id. Kalau masih, varian TIDAK BOLEH dihapus -- MySQL akan menolak
     * (foreign key constraint) dan lebih baik dicegah dengan pesan yang jelas di UI
     * daripada dibiarkan jatuh ke error SQL mentah (lihat Brand::alasanTidakBisaDihapus()
     * untuk pola yang sama).
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        $bagianTerpakai = [];

        if ($this->produksiHarians()->exists()) {
            $bagianTerpakai[] = 'produksi harian';
        }

        if ($this->produksiEksternals()->exists()) {
            $bagianTerpakai[] = 'produksi eksternal';
        }

        if ($this->pengirimanDetails()->exists()) {
            $bagianTerpakai[] = 'detail pengiriman';
        }

        if ($this->pesananDetails()->exists()) {
            $bagianTerpakai[] = 'detail pesanan';
        }

        if ($this->targetProduksis()->exists()) {
            $bagianTerpakai[] = 'target produksi';
        }

        if ($this->penyesuaianStoks()->exists()) {
            $bagianTerpakai[] = 'penyesuaian stok';
        }

        if ($this->stokOpnameDetails()->exists()) {
            $bagianTerpakai[] = 'detail stok opname';
        }

        if ($this->cuttingHarianDetails()->exists()) {
            $bagianTerpakai[] = 'hasil cutting harian';
        }

        if ($this->sablonHarians()->exists()) {
            $bagianTerpakai[] = 'hasil sablon harian';
        }

        if (empty($bagianTerpakai)) {
            return null;
        }

        return 'Varian "' . $this->nama_lengkap . '" masih punya data ' . implode(', ', $bagianTerpakai)
            . ' terkait, jadi tidak bisa dihapus. Hapus/pindahkan data tersebut dulu.';
    }
}
