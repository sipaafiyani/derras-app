<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sistem invoicing PER-ITEM ke vendor (subkontraktor) dengan tracking pembayaran parsial
 * lewat PembayaranVendor -- paralel App\Models\InvoiceBrand (ke brand/customer), pola sama
 * persis. Dibuat lewat bulk action "Buat Surat Jalan & Invoice" di ProduksiEksternalsTable
 * (pilih beberapa baris ProduksiEksternal dari vendor yang sama, belum pernah ditagih), TIDAK
 * ada form Create manual terpisah.
 *
 * SENGAJA terpisah total dari App\Filament\Pages\RekapPembayaranSubkontraktor (laporan
 * REKAP lama, dihitung live dari produksi_eksternals) -- keduanya tidak saling mengacu lewat
 * foreign key atau query apa pun, persis pola InvoiceBrand vs TagihanBrand lama.
 */
class InvoiceVendor extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'invoice_vendors';

    protected $fillable = [
        'subkontraktor_id',
        'nomor',
        'tanggal_tagihan',
        'keterangan',
        'dibatalkan_at',
    ];

    protected $casts = [
        'dibatalkan_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (InvoiceVendor $invoiceVendor) {
            if (blank($invoiceVendor->nomor)) {
                $invoiceVendor->nomor = static::generateNomor(
                    filled($invoiceVendor->tanggal_tagihan) ? Carbon::parse($invoiceVendor->tanggal_tagihan) : null,
                );
            }
        });
    }

    /**
     * Generate nomor format "IV/2026/08/0001" (reset per bulan, dicari dari nomor TERBESAR
     * yang sudah ada untuk prefix bulan yang sama, bukan COUNT(*)) -- pola sama persis
     * dengan Pembayaran::generateNomorKwitansi() (format "KWT/YYYY/MM/0001").
     */
    public static function generateNomor(?Carbon $tanggal = null): string
    {
        $tanggal ??= now();
        $prefix = 'IV/' . $tanggal->format('Y') . '/' . $tanggal->format('m') . '/';

        $nomorTerakhir = static::query()
            ->where('nomor', 'like', $prefix . '%')
            ->orderByDesc('nomor')
            ->value('nomor');

        $urutan = $nomorTerakhir
            ? ((int) substr($nomorTerakhir, strlen($prefix))) + 1
            : 1;

        return $prefix . str_pad((string) $urutan, 4, '0', STR_PAD_LEFT);
    }

    public function subkontraktor(): BelongsTo
    {
        return $this->belongsTo(Subkontraktor::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(InvoiceVendorDetail::class);
    }

    public function pembayaranVendors(): HasMany
    {
        return $this->hasMany(PembayaranVendor::class);
    }

    /**
     * Semua PembayaranVendorDetail yang menyasar baris-baris detail tagihan ini -- lewat
     * hasManyThrough, pola sama dengan InvoiceBrand::pembayaranDetails().
     */
    public function pembayaranVendorDetails(): HasManyThrough
    {
        return $this->hasManyThrough(
            PembayaranVendorDetail::class,
            InvoiceVendorDetail::class,
            'invoice_vendor_id', // FK di invoice_vendor_details yang nunjuk ke invoice_vendors
            'invoice_vendor_detail_id', // FK di pembayaran_vendor_details yang nunjuk ke invoice_vendor_details
        );
    }

    public function getTotalTagihanAttribute(): float
    {
        return (float) $this->details()->sum('subtotal');
    }

    /**
     * Total dibayar GABUNGAN dari DUA sumber -- pola sama persis dengan
     * InvoiceBrand::getTotalDibayarAttribute() (versi TANPA sumber batch, karena
     * PembayaranVendor cuma punya SATU target invoice_vendor_id, tidak ada konsep batch di
     * sisi vendor):
     * - Mode Nominal: SUM(nominal_langsung) dari PembayaranVendor milik invoice ini yang
     *   mode='nominal'.
     * - Mode Per Item: SUM(nominal) lewat pembayaranVendorDetails() (hasManyThrough).
     */
    public function getTotalDibayarAttribute(): float
    {
        $dariModeNominal = (float) $this->pembayaranVendors()->where('mode', 'nominal')->sum('nominal_langsung');
        $dariModePerItem = (float) $this->pembayaranVendorDetails()->sum('nominal');

        return $dariModeNominal + $dariModePerItem;
    }

    public function getSisaTagihanAttribute(): float
    {
        return max(0.0, $this->total_tagihan - $this->total_dibayar);
    }

    public function getSudahDibatalkanAttribute(): bool
    {
        return $this->dibatalkan_at !== null;
    }

    /**
     * @return 'dibatalkan'|'lunas'|'sebagian_dibayar'|'belum_dibayar'
     */
    public function getStatusPembayaranAttribute(): string
    {
        // sudah_dibatalkan DICEK DULU -- override status lunas/sebagian/belum biasa. Aman
        // secara logika: batalkan() SENDIRI menolak berjalan kalau total_dibayar > 0 (lihat
        // dokblok method itu), jadi invoice yang statusnya 'dibatalkan' di sini SELALU juga
        // 'belum_dibayar' by construction -- tapi 'dibatalkan' tetap lebih relevan
        // ditampilkan ketimbang 'belum_dibayar', pola sama dengan
        // InvoiceBrand::getStatusPembayaranAttribute() vs sudah_dibatalkan-nya (lihat juga
        // InvoiceBrandsTable, sudah_dibatalkan selalu dicek duluan sebelum status_pembayaran
        // di kolom Status).
        if ($this->sudah_dibatalkan) {
            return 'dibatalkan';
        }

        // total_dibayar/total_tagihan masing-masing bukan properti yang di-cache Eloquent
        // (accessor biasa, dihitung ulang tiap diakses) -- ditampung ke variabel lokal dulu
        // supaya query agregatnya cuma jalan SEKALI, bukan dua/tiga kali -- pola sama dengan
        // InvoiceBrand::getStatusPembayaranAttribute().
        $totalDibayar = $this->total_dibayar;
        $totalTagihan = $this->total_tagihan;

        if ($totalTagihan > 0 && $totalDibayar >= $totalTagihan) {
            return 'lunas';
        }

        if ($totalDibayar > 0) {
            return 'sebagian_dibayar';
        }

        return 'belum_dibayar';
    }

    /**
     * Batalkan invoice ini -- MELEPAS KEMBALI seluruh ProduksiEksternal yang tertaut (supaya
     * bisa ditagih ulang lewat InvoiceVendor lain di kemudian hari) dengan cara menghapus
     * SELURUH InvoiceVendorDetail milik invoice ini -- ProduksiEksternal::getSudahDitagihAttribute()
     * cek keberadaan invoiceVendorDetail(), jadi begitu baris InvoiceVendorDetail-nya hilang,
     * ProduksiEksternal otomatis "lepas" tanpa perlu disentuh sama sekali.
     *
     * BEDA dari InvoiceBrand::alasanTidakBisaDibatalkan() (return string|null, dicek DULU
     * sebelum caller memanggil update()) -- di sini method ini SENDIRI yang menolak lewat
     * exception kalau tidak valid, dipanggil langsung tanpa guard terpisah di caller (pola
     * yang diminta eksplisit untuk fitur ini). SENGAJA TIDAK REVERSIBLE (tidak ada
     * "Aktifkan Kembali" seperti InvoiceBrand) -- begitu InvoiceVendorDetail dihapus, tidak
     * ada cara aman merekonstruksinya (ProduksiEksternal yang dilepas bisa saja sudah masuk
     * InvoiceVendor LAIN di antara waktu pembatalan dan percobaan "aktifkan kembali").
     *
     * @throws RuntimeException kalau sudah ada pembayaran tercatat (mode apa pun, sebagian
     *         ataupun lunas) -- pengecekan bisnis, BUKAN sekadar guard FK (details TETAP
     *         aman dihapus secara FK selama total_dibayar == 0, karena itu artinya belum ada
     *         satu pun PembayaranVendorDetail yang menunjuk ke detail invoice ini).
     */
    public function batalkan(): void
    {
        $totalDibayar = $this->total_dibayar;

        if ($totalDibayar > 0) {
            throw new RuntimeException(
                'Tidak bisa dibatalkan, sudah ada pembayaran tercatat sebesar Rp '
                . number_format($totalDibayar, 0, ',', '.') . '. Hapus pembayaran terkait dulu.'
            );
        }

        DB::transaction(function () {
            $this->details()->delete();
            $this->dibatalkan_at = now();
            $this->save();
        });
    }

    /**
     * Cek apakah tagihan ini masih dipakai di tabel lain lewat foreign key invoice_vendor_id.
     * Kalau masih, TIDAK BOLEH dihapus -- pola sama dengan InvoiceBrand::alasanTidakBisaDihapus().
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        if (! $this->pembayaranVendors()->exists()) {
            return null;
        }

        return 'Tagihan "' . $this->nomor . '" masih punya data pembayaran terkait, jadi tidak bisa dihapus.'
            . ' Hapus/pindahkan data tersebut dulu.';
    }
}
