<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * DUA MAKNA BARIS berbeda hidup di tabel yang sama (tagihan_brands), dibedakan lewat
 * tanggal_buat -- keputusan sadar untuk repurpose tabel ini (bukan bikin tabel baru), jadi
 * WAJIB dipahami sebelum mengubah model ini lagi:
 *
 * 1. Baris LAMA ("rekap periode") -- dibuat App\Filament\Pages\TagihanBrand (cetak/tandai
 *    lunas), tanggal_buat SELALU NULL, WAJIB punya tanggal_mulai+tanggal_selesai.
 *    total_tagihan & status adalah KOLOM ASLI tersimpan (snapshot historis yang di-lock
 *    saat dicetak) -- akses langsung $record->total_tagihan / $record->status, JANGAN
 *    pernah tambahkan accessor getTotalTagihanAttribute()/getStatusAttribute() di model
 *    ini, itu akan MENIMPA DIAM-DIAM kolom asli utk baris-baris ini (Eloquent accessor
 *    selalu menang atas atribut mentah).
 * 2. Baris BARU ("batch invoice") -- dibuat lewat alur InvoiceBrand+TagihanBrandInvoice
 *    (lihat App\Models\TagihanBrandInvoice), tanggal_buat SELALU TERISI, tanggal_mulai/
 *    selesai NULL. Total/status untuk baris jenis ini dihitung dinamis lewat accessor
 *    BERNAMA BEDA (totalTagihanInvoice, totalDibayar, sisaBelumDibayar, statusOtomatis) --
 *    sengaja bukan nama yang sama dengan kolom asli, supaya baris LAMA tidak ikut
 *    terpengaruh sama sekali.
 */
class TagihanBrandRecord extends Model
{
    // Nama class sengaja beda dari nama tabel (lihat migration create_tagihan_brands_table)
    // supaya tidak bentrok dengan namespace App\Filament\Pages\TagihanBrand, jadi nama tabel
    // harus di-set eksplisit di sini.
    protected $table = 'tagihan_brands';

    protected $fillable = [
        'brand_id',
        'tanggal_mulai',
        'tanggal_selesai',
        'tanggal_buat',
        'total_tagihan',
        'status',
        'tanggal_jatuh_tempo',
        'tanggal_dibayar',
        'catatan',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * Cuma baris "batch invoice" BARU (tanggal_buat terisi) -- dipakai
     * App\Filament\Resources\TagihanBrandRecords\TagihanBrandRecordResource supaya baris
     * "rekap periode" LAMA (tanggal_buat null, milik App\Filament\Pages\TagihanBrand) tidak
     * pernah ikut muncul/bisa diedit lewat Resource baru ini -- lihat dokblok kelas ini.
     */
    public function scopeBatch(Builder $query): Builder
    {
        return $query->whereNotNull('tanggal_buat');
    }

    /**
     * Invoice yang tergabung dalam batch tagihan ini -- lewat pivot tagihan_brand_invoices.
     * Cuma relevan utk baris BARU (lihat dokblok kelas ini); baris LAMA tidak akan pernah
     * punya invoice tergabung sama sekali (koleksi selalu kosong).
     */
    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(
            InvoiceBrand::class,
            'tagihan_brand_invoices',
            'tagihan_brand_id',
            'invoice_brand_id',
        );
    }

    /**
     * Pembayaran yang mengacu LANGSUNG ke batch tagihan ini (bukan ke InvoiceBrand tunggal
     * lewat invoice_brand_id lama) -- lihat kolom tagihan_brand_id di migration
     * alter_pembayarans_add_tagihan_brand_id.
     */
    public function pembayarans(): HasMany
    {
        return $this->hasMany(Pembayaran::class, 'tagihan_brand_id');
    }

    /**
     * Total tagihan batch = SUM InvoiceBrand::getTotalNilaiTagihanAttribute() dari SELURUH
     * invoice yang tergabung di batch ini -- DIDELEGASIKAN PENUH ke accessor InvoiceBrand
     * (BUKAN dihitung ulang independen lewat SUM(qty*harga_satuan) mentah seperti
     * sebelumnya). Ini SENGAJA diubah -- versi lama menghitung ulang dari
     * invoice_brand_details langsung, jadi tidak pernah ikut retur-aware saat fitur Retur
     * Barang dibangun (lihat InvoiceBrandDetail::getSubtotalEfektifAttribute()), membuat
     * total batch dan SUM total invoice anggotanya bisa berbeda kalau ada retur di salah
     * satu invoice -- ditemukan lewat investigasi Batch #18 (beda Rp 1.053.000, persis
     * sebesar retur di salah satu invoice anggotanya). Dengan delegasi penuh ini, angka
     * batch OTOMATIS ikut retur-aware kapan pun rumus InvoiceBrand berubah lagi di masa
     * depan -- tidak perlu diingat untuk disinkronkan manual lagi.
     *
     * NAMA SENGAJA "totalTagihanInvoice" (bukan "totalTagihan"/"total_tagihan") -- lihat
     * dokblok kelas ini, supaya TIDAK menimpa kolom asli total_tagihan yang dipakai baris
     * LAMA (rekap periode).
     *
     * $this->invoices (properti, bukan invoices()) memicu SATU query untuk daftar invoice-nya
     * sendiri; ->sum(closure) memanggil accessor total_nilai_tagihan PER invoice (N+1 kecil,
     * pola yang SAMA dengan InvoiceBrand::pembayaranDetails() -- diterima di codebase ini
     * untuk jumlah baris yang wajar, jumlah invoice per batch jauh lebih kecil dari jumlah
     * baris invoice_brand_details).
     */
    public function getTotalTagihanInvoiceAttribute(): float
    {
        return (float) $this->invoices->sum(fn (InvoiceBrand $invoice): float => $invoice->total_nilai_tagihan);
    }

    /**
     * Total dibayar batch = SUM InvoiceBrand::getTotalDibayarAttribute() dari SELURUH
     * invoice yang tergabung di batch ini -- DIDELEGASIKAN PENUH (BUKAN query terpisah ke
     * tabel pembayarans/pembayaran_details lagi seperti sebelumnya). Menambal bug: versi
     * lama SENGAJA cuma menjumlah Pembayaran yang tagihan_brand_id-nya = batch ini,
     * sehingga saat Pembayaran Mode Nominal tingkat batch dibuat (bayar lump-sum ke SELURUH
     * batch), angka INI (level batch) langsung benar/"Lunas" -- padahal
     * InvoiceBrand::getTotalDibayarAttribute() milik invoice-invoice anggotanya TIDAK
     * pernah tahu soal pembayaran itu sama sekali (invoice_brand_id pembayaran itu NULL),
     * jadi tetap "Belum Dibayar" -- inilah akar bug Batch #18 yang dilaporkan user.
     * PembayaranBatchAlokasi (lihat App\Models\PembayaranBatchAlokasi +
     * Pembayaran::alokasikanNominalBatchKeInvoice()) sekarang mengatribusikan nominal
     * batch itu ke invoice-invoice anggotanya secara FIFO, jadi
     * InvoiceBrand::getTotalDibayarAttribute() sudah tahu soal pembayaran batch juga --
     * dengan delegasi penuh di sini, TagihanBrandRecord dan InvoiceBrand SELALU sinkron
     * (satu sumber kebenaran: InvoiceBrand), tidak ada lagi dua jalur hitung independen
     * yang bisa saling bertentangan.
     */
    public function getTotalDibayarAttribute(): float
    {
        return (float) $this->invoices->sum(fn (InvoiceBrand $invoice): float => $invoice->total_dibayar);
    }

    public function getSisaBelumDibayarAttribute(): float
    {
        return max(0.0, $this->total_tagihan_invoice - $this->total_dibayar);
    }

    /**
     * @return 'belum'|'sebagian'|'lunas'
     */
    public function getStatusOtomatisAttribute(): string
    {
        if ($this->total_dibayar <= 0) {
            return 'belum';
        }

        if ($this->sisa_belum_dibayar <= 0) {
            return 'lunas';
        }

        return 'sebagian';
    }

    /**
     * Cek apakah batch ini masih punya pembayaran terkait (baik lewat tagihan_brand_id
     * langsung, MAUPUN lewat invoice_brand_id salah satu invoice yang tergabung di batch
     * ini -- alokasi Mode Per Item BARU per-invoice, lihat PembayaranDetail::booted()).
     * Kalau masih, batch TIDAK BOLEH dihapus -- pola sama dengan
     * InvoiceBrand::alasanTidakBisaDihapus().
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        $adaPembayaranLangsung = $this->pembayarans()->exists();

        $adaPembayaranPerInvoice = DB::table('pembayaran_details')
            ->join('invoice_brands', 'pembayaran_details.invoice_brand_id', '=', 'invoice_brands.id')
            ->join('tagihan_brand_invoices', 'invoice_brands.id', '=', 'tagihan_brand_invoices.invoice_brand_id')
            ->where('tagihan_brand_invoices.tagihan_brand_id', $this->id)
            ->exists();

        if (! $adaPembayaranLangsung && ! $adaPembayaranPerInvoice) {
            return null;
        }

        return 'Batch tagihan ini masih punya data pembayaran terkait, jadi tidak bisa dihapus.'
            . ' Hapus data pembayaran tersebut dulu.';
    }

    /**
     * Cek apakah 1 invoice tertentu boleh DILEPAS dari batch ini (mis. saat admin
     * meng-uncheck-nya lewat form Edit) -- ditolak kalau invoice itu sudah punya alokasi
     * pembayaran DALAM batch ini, lewat SALAH SATU dari dua jalur:
     * - Mode Per Item BARU (per-invoice, lewat PembayaranDetailBatchRepeater) -- cek asli,
     *   TIDAK diubah.
     * - Mode Nominal tingkat batch (BARU, lewat PembayaranBatchAlokasi -- lihat
     *   Pembayaran::alokasikanNominalBatchKeInvoice()) -- DITAMBAHKAN sebagai bagian
     *   penambalan bug Batch #18: tanpa cek ini, invoice yang sudah kebagian alokasi FIFO
     *   dari pembayaran nominal batch bisa saja "dilepas" dari batch-nya begitu saja,
     *   meninggalkan alokasi yang tidak lagi jelas menyasar batch mana.
     * Supaya riwayat pembayaran tidak jadi yatim/tidak jelas menyasar batch mana kalau
     * invoice-nya dilepas begitu saja.
     *
     * @return string|null Alasan kenapa tidak bisa dilepas, atau null kalau aman dilepas.
     */
    public function alasanTidakBisaMelepasInvoice(InvoiceBrand $invoice): ?string
    {
        $adaAlokasiPerItem = DB::table('pembayaran_details')
            ->join('pembayarans', 'pembayaran_details.pembayaran_id', '=', 'pembayarans.id')
            ->where('pembayarans.tagihan_brand_id', $this->id)
            ->where('pembayaran_details.invoice_brand_id', $invoice->id)
            ->exists();

        $adaAlokasiNominalBatch = DB::table('pembayaran_batch_alokasis')
            ->join('pembayarans', 'pembayaran_batch_alokasis.pembayaran_id', '=', 'pembayarans.id')
            ->where('pembayarans.tagihan_brand_id', $this->id)
            ->where('pembayaran_batch_alokasis.invoice_brand_id', $invoice->id)
            ->exists();

        if (! $adaAlokasiPerItem && ! $adaAlokasiNominalBatch) {
            return null;
        }

        return 'Invoice "' . $invoice->nomor_tagihan . '" sudah punya alokasi pembayaran di batch ini,'
            . ' jadi tidak bisa dilepas. Hapus dulu pembayaran terkait.';
    }
}
