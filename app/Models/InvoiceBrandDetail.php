<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class InvoiceBrandDetail extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'invoice_brand_details';

    protected $fillable = [
        'invoice_brand_id',
        'pengiriman_detail_id',
        // artikel_variant_id & harga_satuan TETAP fillable (dan tetap kolom asli di DB),
        // tapi nilainya sekarang SELALU di-derive ulang dari pengiriman_detail_id di
        // booted() di bawah -- lihat catatan lengkap di sana. Tidak lagi diinput bebas oleh
        // user lewat form (lihat InvoiceBrandForm: field artikel_variant_id sudah dihapus
        // dari form, harga_satuan jadi disabled+dehydrated(false)).
        'artikel_variant_id',
        'qty',
        'harga_satuan',
    ];

    protected static function booted(): void
    {
        // Dipakai untuk 'creating' MAUPUN 'updating' (bukan cuma 'creating') -- beda dari
        // PembayaranDetail yang create-only/immutable, InvoiceBrandDetail BISA diedit
        // (InvoiceBrand punya halaman Edit), jadi kalau pengiriman_detail_id baris ini
        // diganti ke pengiriman lain saat edit, artikel_variant_id & harga_satuan harus
        // ikut di-derive ulang, dan validasi sisa_belum_ditagih harus tetap berlaku juga
        // untuk update, bukan cuma create.
        $deriveDanValidasi = function (InvoiceBrandDetail $detail) {
            // PengirimanDetail::find() dipakai (bukan $detail->pengirimanDetail) supaya
            // selalu baca data TERKINI dari DB -- lihat catatan yang sama di
            // TargetProduksi::updateStatusOtomatis().
            $pengirimanDetail = PengirimanDetail::find($detail->pengiriman_detail_id);

            if (! $pengirimanDetail) {
                throw new RuntimeException('Baris pengiriman (pengiriman_detail) tidak ditemukan.');
            }

            // Backup validasi di level model -- lihat dokblok alasanTidakBisaDisimpan().
            // $detail->exists ? $detail->id : null: saat 'creating' baris ini belum punya
            // ID (belum boleh mengecualikan dirinya sendiri, memang belum pernah tersimpan
            // sebelumnya), saat 'updating' baris ini SUDAH exists dan qty lama-nya sendiri
            // tidak boleh ikut dihitung sebagai "sudah ditagih" saat validasi ulang qty baru.
            $alasan = static::alasanTidakBisaDisimpan(
                $pengirimanDetail,
                (int) $detail->qty,
                $detail->exists ? $detail->id : null,
            );

            if ($alasan !== null) {
                throw new RuntimeException($alasan);
            }

            // artikel_variant_id & harga_satuan SELALU di-derive dari PengirimanDetail yang
            // dipilih -- harga_satuan sengaja dari harga_jual_saat_itu (harga historis PADA
            // SAAT barang itu dikirim), BUKAN dari Artikel::harga_jual_per_pcs terkini,
            // supaya invoice konsisten dengan harga yang benar-benar berlaku saat
            // pengiriman terjadi.
            $detail->artikel_variant_id = $pengirimanDetail->artikel_variant_id;
            $detail->harga_satuan = $pengirimanDetail->harga_jual_saat_itu;
        };

        static::creating($deriveDanValidasi);
        static::updating($deriveDanValidasi);
    }

    public function invoiceBrand(): BelongsTo
    {
        return $this->belongsTo(InvoiceBrand::class);
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class);
    }

    public function pengirimanDetail(): BelongsTo
    {
        return $this->belongsTo(PengirimanDetail::class);
    }

    public function pembayaranDetail(): HasMany
    {
        return $this->hasMany(PembayaranDetail::class, 'invoice_brand_detail_id');
    }

    /**
     * PENAMBAHAN BARU untuk fitur Retur Barang -- lihat App\Models\InvoiceBrandDetailRetur.
     * Bisa lebih dari satu baris retur untuk InvoiceBrandDetail yang sama (retur bertahap).
     */
    public function retur(): HasMany
    {
        return $this->hasMany(InvoiceBrandDetailRetur::class);
    }

    /**
     * PENAMBAHAN BARU -- total qty yang sudah diretur dari baris tagihan ini, dari SEMUA
     * baris InvoiceBrandDetailRetur terkait (bisa retur bertahap). SUM on-the-fly (bukan
     * kolom running-total), pola yang sama dengan getQtyDibayarAttribute() di bawah.
     */
    public function getQtyReturAttribute(): int
    {
        return (int) $this->retur()->sum('qty_retur');
    }

    /**
     * PENAMBAHAN BARU -- qty "efektif" baris tagihan ini setelah dikurangi retur, tidak
     * boleh negatif (dijaga di InvoiceBrandDetailRetur::alasanTidakBisaDisimpan(), tapi tetap
     * di-max() di sini juga supaya angka yang ditampilkan tidak pernah minus -- pola yang
     * sama dengan getSisaQtyAttribute() di bawah).
     */
    public function getQtyEfektifAttribute(): int
    {
        return max(0, (int) $this->qty - $this->qty_retur);
    }

    /**
     * PENAMBAHAN BARU -- subtotal SETELAH memperhitungkan retur (qty_efektif, bukan qty
     * mentah) x harga_satuan. Dipakai InvoiceBrand::getTotalNilaiTagihanAttribute() sebagai
     * sumber SUM yang baru -- lihat dokblok lengkap perubahan itu di sana. getSubtotalAttribute()
     * (qty mentah, TANPA memperhitungkan retur) di atas TIDAK diubah/dihapus -- tetap
     * merepresentasikan nilai tagihan ASLI sebelum retur, untuk keperluan tampilan
     * perbandingan (lihat InvoiceBrandInfolist: subtotal asli di-strikethrough kalau ada
     * retur, subtotal_efektif ditampilkan berdampingan).
     */
    public function getSubtotalEfektifAttribute(): float
    {
        return (float) $this->qty_efektif * (float) $this->harga_satuan;
    }

    public function getSubtotalAttribute(): float
    {
        return (float) $this->qty * (float) $this->harga_satuan;
    }

    public function getQtyDibayarAttribute(): int
    {
        return (int) $this->pembayaranDetail()->sum('qty_dibayar');
    }

    /**
     * Sisa qty yang belum dibayar, tidak boleh negatif (kalau karena suatu sebab
     * qty_dibayar melebihi qty -- seharusnya tidak pernah terjadi karena sudah dicegah di
     * PembayaranDetail::alasanTidakBisaDisimpan(), tapi tetap dijaga di sini juga supaya
     * angka yang ditampilkan tidak pernah minus).
     */
    public function getSisaQtyAttribute(): int
    {
        return max(0, (int) $this->qty - $this->qty_dibayar);
    }

    public function getStatusLunasAttribute(): bool
    {
        return $this->qty_dibayar >= $this->qty;
    }

    /**
     * Validasi bersama dipakai di DUA tempat sekaligus (satu jadi backup yang lain, bukan
     * cuma dekoratif): closure ->rule() di InvoiceBrandForm untuk pesan error yang ramah
     * SEBELUM submit, dan di model event 'creating'/'updating' di atas supaya validasi
     * tetap konsisten berlaku meskipun data masuk lewat jalur lain yang tidak lewat form
     * Filament sama sekali -- pola sama persis dengan
     * PembayaranDetail::alasanTidakBisaDisimpan().
     *
     * $abaikanId dipakai saat EDIT baris yang sudah ada -- supaya qty LAMA baris itu
     * sendiri tidak ikut dihitung sebagai "sudah ditagih" saat divalidasi ulang terhadap
     * qty BARU.
     *
     * @return string|null Pesan error kalau tidak valid, null kalau aman disimpan.
     */
    public static function alasanTidakBisaDisimpan(
        PengirimanDetail $pengirimanDetail,
        int $qty,
        ?int $abaikanId = null,
    ): ?string {
        if ($qty <= 0) {
            return 'Qty harus lebih dari 0.';
        }

        $sudahDitagih = (int) static::query()
            ->where('pengiriman_detail_id', $pengirimanDetail->id)
            ->when($abaikanId, fn ($query, $id) => $query->where('id', '!=', $id))
            ->sum('qty');

        $sisaBelumDitagih = $pengirimanDetail->jumlah_dikirim - $sudahDitagih;

        if ($qty > $sisaBelumDitagih) {
            $namaVarian = $pengirimanDetail->artikelVariant->nama_lengkap;

            return "Qty melebihi sisa belum ditagih. Sisa belum ditagih {$namaVarian}: {$sisaBelumDitagih} pcs.";
        }

        return null;
    }

    /**
     * Cek apakah baris tagihan ini masih dipakai di tabel lain lewat foreign key
     * invoice_brand_detail_id. Kalau masih, baris ini TIDAK BOLEH dihapus -- MySQL akan
     * menolak (foreign key constraint, pembayaran_details.invoice_brand_detail_id restrict
     * on delete) dan lebih baik dicegah dengan pesan yang jelas di UI daripada dibiarkan
     * jatuh ke error SQL mentah.
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        if ($this->pembayaranDetail()->exists()) {
            return 'Baris tagihan untuk "' . $this->artikelVariant->nama_lengkap . '" masih punya data pembayaran'
                . ' terkait, jadi tidak bisa dihapus. Hapus/pindahkan data tersebut dulu.';
        }

        // PENAMBAHAN BARU (fitur Retur Barang) -- tanpa ini, coba hapus baris tagihan yang
        // sudah punya retur akan gagal dengan error SQL mentah (FK RESTRICT dari
        // invoice_brand_detail_retur.invoice_brand_detail_id), bukan pesan ramah seperti
        // guard pembayaranDetail() di atas. ->retur()->exists() dipakai (bukan ->retur->count()
        // atau sejenisnya) supaya cuma EXISTS query, tidak perlu load seluruh baris retur ke
        // memori cuma untuk cek ada/tidaknya.
        if ($this->retur()->exists()) {
            return 'Tidak bisa dihapus, baris tagihan untuk "' . $this->artikelVariant->nama_lengkap . '" sudah memiliki riwayat retur'
                . " (total {$this->qty_retur} pcs). Hapus atau batalkan retur terkait terlebih dahulu.";
        }

        return null;
    }
}
