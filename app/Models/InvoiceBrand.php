<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Sistem invoicing PER-ITEM dengan tracking pembayaran parsial (lihat App\Models\Pembayaran,
 * App\Models\PembayaranDetail) -- qty & harga_satuan tiap InvoiceBrandDetail adalah input
 * manual/snapshot, TIDAK diambil atau divalidasi dari pengiriman_details.
 *
 * SENGAJA terpisah total dari App\Filament\Pages\TagihanBrand (laporan REKAP tagihan brand
 * per periode, dihitung live dari pengiriman_details). Keduanya tidak saling mengacu lewat
 * foreign key atau query apa pun -- jangan asumsikan totalnya akan selalu sama untuk brand
 * yang sama, karena sumber datanya memang berbeda.
 */
class InvoiceBrand extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table
    // (dipakai konsisten untuk semua model di project ini, jangan andalkan auto-pluralization
    // Eloquent).
    protected $table = 'invoice_brands';

    protected $fillable = [
        'brand_id',
        'pengiriman_id',
        'nomor_tagihan',
        'tanggal_tagihan',
        'keterangan',
        'dibatalkan_at',
        'alasan_pembatalan',
    ];

    protected $casts = [
        'dibatalkan_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (InvoiceBrand $invoiceBrand) {
            if (blank($invoiceBrand->nomor_tagihan)) {
                // Berbasis tanggal_tagihan (BUKAN now()) -- pola sama persis dengan
                // Pengiriman::booted() men-generate no_surat_jalan dari tanggal_kirim, supaya
                // prefix tanggal di nomor invoice konsisten dengan tanggal yang dipilih user,
                // bukan tanggal request diproses.
                $invoiceBrand->nomor_tagihan = static::generateNomorTagihan(
                    filled($invoiceBrand->tanggal_tagihan) ? Carbon::parse($invoiceBrand->tanggal_tagihan) : null,
                );
            }
        });
    }

    /**
     * Generate nomor tagihan format DRS/INV{yymmdd}{urutan 2-digit}, mis. DRS/INV26083101 --
     * diminta user supaya senada dengan format no_surat_jalan (DRS/SJ/{yymmdd}{urutan}, lihat
     * Pengiriman::booted()). Urutan RESET TIAP HARI (global lintas brand, bukan per-brand --
     * sama persis konvensi urutan_harian Pengiriman), dicari dari nomor TERBESAR yang sudah
     * ada untuk prefix tanggal yang sama (bukan COUNT(*), supaya tetap aman kalau ada baris
     * yang pernah dihapus di tengah -- urutan tidak akan bentrok/terpakai ulang).
     *
     * GANTI FORMAT (bukan penerus urutan lama INV/YYYY/MM/0001) -- SENGAJA, atas permintaan
     * user, "data lama biarkan saja". Prefix baru ('DRS/INV...') tidak pernah cocok dengan
     * baris lama ('INV/YYYY/MM/...'), jadi otomatis tidak akan bentrok/terhitung ganda dengan
     * nomor format lama yang sudah ada -- tidak perlu migration/backfill apa pun.
     */
    public static function generateNomorTagihan(?Carbon $tanggal = null): string
    {
        $tanggal ??= now();
        $prefix = 'DRS/INV' . $tanggal->format('ymd');

        $nomorTerakhir = static::query()
            ->where('nomor_tagihan', 'like', $prefix . '%')
            ->orderByDesc('nomor_tagihan')
            ->value('nomor_tagihan');

        $urutan = $nomorTerakhir
            ? ((int) substr($nomorTerakhir, strlen($prefix))) + 1
            : 1;

        if ($urutan > 99) {
            throw new RuntimeException(
                "Batas maksimal 99 invoice per hari sudah tercapai untuk tanggal {$tanggal->toDateString()}."
            );
        }

        return $prefix . str_pad((string) $urutan, 2, '0', STR_PAD_LEFT);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function detail(): HasMany
    {
        return $this->hasMany(InvoiceBrandDetail::class);
    }

    public function pembayarans(): HasMany
    {
        return $this->hasMany(Pembayaran::class);
    }

    /**
     * Pengiriman sumber invoice ini -- cuma terisi utk InvoiceBrand yang dibuat lewat alur
     * BARU (1 Pengiriman -> otomatis 1 InvoiceBrand). InvoiceBrand LAMA (dibuat manual,
     * pilih artikel per baris) punya pengiriman_id = null, relasi ini balik null untuk itu.
     */
    public function pengiriman(): BelongsTo
    {
        return $this->belongsTo(Pengiriman::class);
    }

    /**
     * Baris pivot yang menghubungkan invoice ini ke TagihanBrandRecord (batch) tempatnya
     * tergabung -- lihat App\Models\TagihanBrandInvoice. Null kalau invoice ini belum
     * dikumpulkan ke tagihan manapun.
     */
    public function tagihanBrandInvoice(): HasOne
    {
        return $this->hasOne(TagihanBrandInvoice::class, 'invoice_brand_id');
    }

    /**
     * TagihanBrandRecord (batch) tempat invoice ini tergabung, lewat pivot
     * tagihan_brand_invoices -- lihat App\Models\TagihanBrandInvoice.
     */
    public function tagihanBrand(): HasOneThrough
    {
        return $this->hasOneThrough(
            TagihanBrandRecord::class,
            TagihanBrandInvoice::class,
            'invoice_brand_id', // FK di TagihanBrandInvoice yang nunjuk ke InvoiceBrand ini
            'id',               // PK di TagihanBrandRecord
            'id',               // PK di InvoiceBrand
            'tagihan_brand_id', // FK di TagihanBrandInvoice yang nunjuk ke TagihanBrandRecord
        );
    }

    /**
     * Semua PembayaranDetail yang menyasar baris-baris detail tagihan ini -- lewat
     * hasManyThrough supaya total qty/nilai dibayar bisa dihitung dalam SATU query agregat
     * (bukan loop per baris detail lalu jumlah manual di PHP, yang berpotensi N+1 kalau
     * dipanggil berulang di halaman List -- lihat withSum() di InvoiceBrandsTable).
     */
    public function pembayaranDetails(): HasManyThrough
    {
        return $this->hasManyThrough(
            PembayaranDetail::class,
            InvoiceBrandDetail::class,
            'invoice_brand_id', // FK di invoice_brand_details yang nunjuk ke invoice_brands
            'invoice_brand_detail_id', // FK di pembayaran_details yang nunjuk ke invoice_brand_details
        );
    }

    /**
     * PENAMBAHAN BARU untuk fitur Retur Barang -- semua InvoiceBrandDetailRetur yang
     * menyasar baris-baris detail tagihan ini, lewat hasManyThrough (pola sama persis dengan
     * pembayaranDetails() di atas) -- dipakai ReturRelationManager sebagai basis
     * $relationship untuk LISTING (query/get tetap didukung HasManyThrough). Create/delete
     * baris retur di RelationManager itu TIDAK lewat relasi ini (HasManyThrough tidak
     * mendukung ->create()) -- lihat catatan lengkap di ReturRelationManager.
     */
    public function retur(): HasManyThrough
    {
        return $this->hasManyThrough(
            InvoiceBrandDetailRetur::class,
            InvoiceBrandDetail::class,
            'invoice_brand_id', // FK di invoice_brand_details yang nunjuk ke invoice_brands
            'invoice_brand_detail_id', // FK di invoice_brand_detail_retur yang nunjuk ke invoice_brand_details
        );
    }

    public function getTotalQtyTagihanAttribute(): int
    {
        return (int) $this->detail()->sum('qty');
    }

    public function getTotalQtyDibayarAttribute(): int
    {
        return (int) $this->pembayaranDetails()->sum('qty_dibayar');
    }

    /**
     * DIUBAH untuk fitur Retur Barang: dulu SUM(qty * harga_satuan) lewat satu query agregat
     * (selectRaw), sekarang SUM(subtotal_efektif) -- subtotal_efektif
     * (InvoiceBrandDetail::getSubtotalEfektifAttribute()) adalah accessor PHP (qty_efektif x
     * harga_satuan, qty_efektif = qty dikurangi retur), BUKAN kolom DB, jadi tidak bisa lagi
     * dihitung lewat selectRaw() di level SQL -- collection detail() di-load lalu dijumlah di
     * PHP lewat ->sum(closure) sebagai gantinya.
     *
     * KONSEKUENSI YANG DIKONFIRMASI (bukan bug): getSisaTagihanAttribute() dan
     * getStatusPembayaranAttribute() di bawah SAMA SEKALI TIDAK diubah kodenya, tapi hasilnya
     * ikut menyesuaikan otomatis karena keduanya bergantung ke method ini -- kalau retur
     * mengurangi nilai tagihan efektif, sisa tagihan & status lunas memang seharusnya ikut
     * turun, ini efek yang diinginkan.
     *
     * UNTUK InvoiceBrandDetail YANG BELUM PERNAH ADA RETUR (qty_retur = 0): qty_efektif =
     * qty (tidak dikurangi apa-apa), jadi subtotal_efektif = subtotal mentah persis seperti
     * sebelumnya -- hasil method ini TIDAK BERUBAH SAMA SEKALI untuk baris tanpa retur (sudah
     * diverifikasi, lihat laporan verifikasi akhir).
     *
     * ->detail (tanpa parenthesis, properti relasi yang di-cache Eloquent, BUKAN
     * ->detail()) memuat baris detail lewat SATU query, bukan per baris. subtotal_efektif
     * per baris di dalamnya TETAP memicu satu query tambahan per baris (lewat qty_retur ->
     * retur()->sum()) -- N+1 yang SAMA seperti yang sudah ada sebelumnya di
     * getQtyDibayarAttribute() (qty_dibayar juga sum() per baris tanpa eager load), jadi
     * bukan regresi performa baru, cuma pola yang sudah diterima di codebase ini untuk
     * jumlah baris detail yang wajar per invoice.
     */
    public function getTotalNilaiTagihanAttribute(): float
    {
        return (float) $this->detail->sum(fn (InvoiceBrandDetail $detail): float => $detail->subtotal_efektif);
    }

    /**
     * Total dibayar GABUNGAN dari EMPAT sumber (lihat dokblok App\Models\Pembayaran):
     * - Mode Nominal LANGSUNG ke invoice ini: SUM(nominal_langsung) dari Pembayaran milik
     *   invoice ini (invoice_brand_id = id ini) yang mode='nominal'.
     * - Mode Per Item LAMA (per artikel): SUM(nominal_dibayar) lewat pembayaranDetails()
     *   (hasManyThrough via InvoiceBrandDetail.invoice_brand_detail_id) -- TIDAK perlu
     *   difilter mode='per_item' secara eksplisit, karena Pembayaran mode='nominal' MEMANG
     *   TIDAK PERNAH punya baris PembayaranDetail sama sekali (dijaga di Pembayaran::booted()).
     * - Mode Per Item BARU (per invoice, dalam batch TagihanBrandRecord): SUM(nominal_dibayar)
     *   dari PembayaranDetail yang invoice_brand_id-nya LANGSUNG menunjuk ke invoice ini
     *   (bukan lewat InvoiceBrandDetail seperti sumber kedua di atas) -- lihat kolom
     *   invoice_brand_id di migration alter_pembayaran_details_add_invoice_brand_id. Tanpa
     *   sumber ketiga ini, invoice yang dibayar lewat alokasi-per-invoice-dalam-batch akan
     *   terlihat "belum dibayar" di level InvoiceBrand (ketahuan lewat pengujian manual saat
     *   Fase 2, bukan cuma dugaan -- overpayment guard PembayaranDetail sempat lolos keliru
     *   sebelum baris ini ditambahkan).
     * - Mode Nominal tingkat BATCH (BARU, menambal bug ditemukan setelah Fase 2 -- lihat
     *   App\Models\PembayaranBatchAlokasi): SUM(nominal) dari PembayaranBatchAlokasi milik
     *   invoice ini -- baris alokasi FIFO OTOMATIS yang dibuat
     *   Pembayaran::alokasikanNominalBatchKeInvoice() setiap kali ada Pembayaran Mode
     *   Nominal yang menyasar tagihan_brand_id (bayar lump-sum ke SELURUH batch). SEBELUM
     *   sumber ke-4 ini ada, pembayaran lump-sum ke batch TIDAK PERNAH terlihat di level
     *   InvoiceBrand manapun sama sekali -- TagihanBrandRecord (dihitung independen, lihat
     *   dokblok di sana) menunjukkan "Lunas" sementara SELURUH invoice anggotanya tetap
     *   "Belum Dibayar" -- inilah bug yang menambal keterbatasan yang tadinya didokumentasikan
     *   di sini ("Fase 2, belum terselesaikan").
     */
    public function getTotalDibayarAttribute(): float
    {
        $dariModeNominal = (float) $this->pembayarans()->where('mode', 'nominal')->sum('nominal_langsung');
        $dariModePerItemLama = (float) $this->pembayaranDetails()->sum('nominal_dibayar');
        $dariModePerItemBaru = (float) PembayaranDetail::where('invoice_brand_id', $this->id)->sum('nominal_dibayar');
        $dariAlokasiBatch = (float) PembayaranBatchAlokasi::where('invoice_brand_id', $this->id)->sum('nominal');

        return $dariModeNominal + $dariModePerItemLama + $dariModePerItemBaru + $dariAlokasiBatch;
    }

    /**
     * Sisa tagihan dalam Rupiah (bukan qty lagi) -- dipakai sebagai batas atas validasi
     * overpayment utk Mode Nominal (lihat Pembayaran::alasanTidakBisaDisimpanNominal()) dan
     * ditampilkan di form/kwitansi. Tidak boleh negatif.
     */
    public function getSisaTagihanAttribute(): float
    {
        return max(0.0, (float) $this->total_nilai_tagihan - $this->total_dibayar);
    }

    /**
     * Status pembayaran GABUNGAN 2 mode, dalam Rupiah (bukan qty) -- menggantikan
     * getStatusLunasAttribute()/getStatusLabelAttribute() (LAMA, qty-based, dihapus) yang
     * tidak bisa merepresentasikan Mode Nominal sama sekali (pembayaran nominal tidak
     * pernah menggerakkan qty_dibayar apa pun, jadi status qty-based akan selalu salah/stuck
     * begitu ada pembayaran nominal).
     *
     * @return 'lunas'|'sebagian_dibayar'|'belum_dibayar'
     */
    public function getStatusPembayaranAttribute(): string
    {
        // total_dibayar/total_nilai_tagihan masing-masing bukan properti yang di-cache
        // Eloquent (accessor biasa, dihitung ulang tiap diakses) -- ditampung ke variabel
        // lokal dulu supaya query agregatnya cuma jalan SEKALI per pemanggilan method ini,
        // bukan dua kali (sekali langsung, sekali lagi lewat sisa_tagihan).
        $totalDibayar = $this->total_dibayar;
        $totalTagihan = $this->total_nilai_tagihan;

        if ($totalTagihan > 0 && $totalDibayar >= $totalTagihan) {
            return 'lunas';
        }

        if ($totalDibayar > 0) {
            return 'sebagian_dibayar';
        }

        return 'belum_dibayar';
    }

    /**
     * Apakah invoice ini sudah dikumpulkan ke TagihanBrandRecord (batch) manapun.
     */
    public function getSudahDitagihAttribute(): bool
    {
        return $this->tagihanBrandInvoice()->exists();
    }

    /**
     * Cek apakah tagihan ini masih dipakai di tabel lain lewat foreign key
     * invoice_brand_id. Kalau masih, tagihan TIDAK BOLEH dihapus -- MySQL akan menolak
     * (foreign key constraint, pembayarans.invoice_brand_id restrict on delete) dan lebih
     * baik dicegah dengan pesan yang jelas di UI daripada dibiarkan jatuh ke error SQL
     * mentah (lihat Brand::alasanTidakBisaDihapus() untuk pola yang sama).
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        if (! $this->pembayarans()->exists()) {
            return null;
        }

        return 'Tagihan "' . $this->nomor_tagihan . '" masih punya data pembayaran terkait, jadi tidak bisa dihapus.'
            . ' Hapus/pindahkan data tersebut dulu.';
    }

    public function getSudahDibatalkanAttribute(): bool
    {
        return $this->dibatalkan_at !== null;
    }

    /**
     * Cek apakah invoice ini boleh DIBATALKAN (bukan dihapus -- lihat dokblok migration
     * alter_invoice_brands_add_pembatalan kenapa "batalkan" dipilih ketimbang hapus untuk
     * invoice yang biasanya lahir 1:1 dari Pengiriman nyata). Ditolak kalau:
     * - Sudah punya pembayaran langsung (pembayarans()) -- sama seperti guard hapus.
     * - Sudah tergabung ke TagihanBrandRecord (batch) manapun -- harus dilepas dulu dari
     *   batch itu (lewat TagihanBrandRecord::alasanTidakBisaMelepasInvoice(), yang sendiri
     *   juga menahan pelepasan kalau sudah ada alokasi pembayaran batch ke invoice ini) --
     *   supaya total_tagihan_invoice batch itu tidak diam-diam berubah gara-gara salah satu
     *   invoice anggotanya dibatalkan.
     *
     * @return string|null Alasan kenapa tidak bisa dibatalkan, atau null kalau aman dibatalkan.
     */
    public function alasanTidakBisaDibatalkan(): ?string
    {
        if ($this->pembayarans()->exists()) {
            return 'Tagihan "' . $this->nomor_tagihan . '" sudah punya data pembayaran langsung, jadi tidak bisa dibatalkan.'
                . ' Hapus data pembayaran tersebut dulu.';
        }

        if ($this->sudah_ditagih) {
            return 'Tagihan "' . $this->nomor_tagihan . '" sudah tergabung ke Tagihan Batch, jadi tidak bisa dibatalkan.'
                . ' Lepaskan dulu dari batch tersebut lewat halaman Tagihan Batch.';
        }

        return null;
    }
}
