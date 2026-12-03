<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pesanan extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'pesanans';

    protected $fillable = [
        'brand_id',
        'nomor_po_brand',
        'tanggal_pesan',
        'status',
        'catatan',
        'dokumen_po',
        // artikel_id/warna_id/jumlah_roll -- modul Cutting & Sablon, lihat dokblok
        // migration alter_pesanans_add_artikel_warna_jumlah_roll. Nullable: PO yang belum
        // masuk alur Cutting & Sablon tetap bisa dibuat tanpa 3 field ini terisi.
        'artikel_id',
        'warna_id',
        'jumlah_roll',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function artikel(): BelongsTo
    {
        return $this->belongsTo(Artikel::class);
    }

    public function warna(): BelongsTo
    {
        return $this->belongsTo(Warna::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(PesananDetail::class);
    }

    /**
     * Modul Cutting & Sablon -- daftar bahan (roll kain) PO ini, bisa >1 baris (warna
     * kombinasi). Lihat dokblok lengkap di PesananBahan.
     */
    public function pesananBahans(): HasMany
    {
        return $this->hasMany(PesananBahan::class);
    }

    /**
     * Modul Cutting & Sablon -- sesi Cutting Harian untuk PO ini. hasOne (bukan hasMany)
     * karena relasinya 1:1 (lihat unique pesanan_id di migration cutting_harians): 1 PO
     * cuma boleh dipotong sekali.
     */
    public function cuttingHarian(): HasOne
    {
        return $this->hasOne(CuttingHarian::class);
    }

    /**
     * Target produksi yang lahir dari pesanan ini (sumber = 'otomatis_pesanan').
     */
    public function targetProduksis(): HasMany
    {
        return $this->hasMany(TargetProduksi::class);
    }

    /**
     * Modul Cutting & Sablon -- label ringkas "nomor PO — artikel / warna" dipakai di
     * Select pesanan_id (CuttingHarianResource) & kolom tabel, supaya operator langsung
     * kenal PO yang dipilih tanpa buka detail. Fallback ke nama brand kalau nomor_po_brand
     * kosong, dan "(artikel belum diisi)" kalau artikel_id belum di-set -- PO seperti ini
     * memang TIDAK akan muncul di pilihan Cutting Harian (lihat query Select di sana), tapi
     * accessor ini tetap aman dipanggil dari tabel index biasa.
     */
    public function getLabelRingkasAttribute(): string
    {
        $nomor = $this->nomor_po_brand ?: $this->brand?->nama_brand ?? "PO #{$this->id}";
        $artikel = $this->artikel?->nama_artikel ?? '(artikel belum diisi)';
        $warna = $this->warna?->nama_warna;

        return $warna ? "{$nomor} — {$artikel} / {$warna}" : "{$nomor} — {$artikel}";
    }

    /**
     * Hitung ulang status pesanan berdasarkan progres pengiriman seluruh detail-nya:
     * - 'pending'            : belum ada satu pcs pun yang terkirim untuk detail manapun.
     * - 'sebagian_terkirim'  : sudah ada yang terkirim, tapi belum semua detail terpenuhi penuh.
     * - 'selesai'            : seluruh detail sudah terkirim penuh (jumlah_terkirim >= jumlah_dipesan).
     *
     * Ini murni kalkulasi (tidak menyimpan/mengubah kolom `status`) -- pemanggil yang
     * memutuskan mau dipakai untuk apa (mis. ditampilkan, atau disinkronkan manual).
     */
    public function getStatusOtomatis(): string
    {
        $details = $this->details()->with('pengirimanDetails')->get();

        if ($details->isEmpty()) {
            return 'pending';
        }

        $totalTerkirim = $details->sum(fn (PesananDetail $detail) => $detail->jumlah_terkirim);

        if ($totalTerkirim <= 0) {
            return 'pending';
        }

        $semuaSelesai = $details->every(
            fn (PesananDetail $detail) => $detail->jumlah_terkirim >= $detail->jumlah_dipesan
        );

        return $semuaSelesai ? 'selesai' : 'sebagian_terkirim';
    }

    /**
     * Cek apakah pesanan ini masih dipakai di tabel lain lewat foreign key pesanan_id
     * (langsung, ATAU tidak langsung lewat pesanan_detail_id di pengiriman_details) --
     * lihat pola yang sama di Brand/Artikel::alasanTidakBisaDihapus().
     *
     * Baris PesananDetail milik pesanan ini SENDIRI cascadeOnDelete (ikut terhapus otomatis
     * kalau pesanan ini dihapus, TIDAK perlu dicek terpisah) -- TAPI kalau salah satu baris
     * detail itu sudah dipakai PengirimanDetail.pesanan_detail_id (RESTRICT, bukan
     * cascade), proses hapus akan gagal DI TENGAH JALAN pada level SQL (pesanans berhasil
     * dihapus, lalu MySQL coba cascade hapus pesanan_details, tapi ditolak RESTRICT oleh
     * pengiriman_details yang masih menunjuk ke situ) -- dicegah lebih awal di sini,
     * bukan dibiarkan jatuh ke error SQL mentah di tengah proses.
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        $bagianTerpakai = [];

        if ($this->targetProduksis()->exists()) {
            $bagianTerpakai[] = 'target produksi';
        }

        if (ProduksiHarian::where('pesanan_id', $this->id)->exists()) {
            $bagianTerpakai[] = 'produksi harian';
        }

        if (ProduksiEksternal::where('pesanan_id', $this->id)->exists()) {
            $bagianTerpakai[] = 'produksi eksternal';
        }

        if ($this->cuttingHarian()->exists()) {
            $bagianTerpakai[] = 'cutting harian';
        }

        if (Pengiriman::where('pesanan_id', $this->id)->exists()) {
            $bagianTerpakai[] = 'pengiriman';
        }

        $idDetail = $this->details()->pluck('id');

        if ($idDetail->isNotEmpty() && PengirimanDetail::whereIn('pesanan_detail_id', $idDetail)->exists()) {
            $bagianTerpakai[] = 'detail pengiriman (lewat salah satu baris item pesanan)';
        }

        if (empty($bagianTerpakai)) {
            return null;
        }

        return 'Pesanan ini masih punya data ' . implode(', ', $bagianTerpakai)
            . ' terkait, jadi tidak bisa dihapus. Hapus/pindahkan data tersebut dulu.';
    }
}
