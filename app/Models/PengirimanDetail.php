<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PengirimanDetail extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'pengiriman_details';

    protected $fillable = [
        'pengiriman_id',
        'pesanan_detail_id',
        'artikel_variant_id',
        'jumlah_dikirim',
    ];

    protected static function booted(): void
    {
        static::creating(function (PengirimanDetail $pengirimanDetail) {
            // Harga (harga_jual_per_pcs) tetap di level Artikel, sama untuk semua varian --
            // diambil lewat artikel milik varian ini.
            $hargaJualPerPcs = $pengirimanDetail->artikelVariant->artikel->harga_jual_per_pcs;

            $pengirimanDetail->harga_jual_saat_itu = $hargaJualPerPcs;
            $pengirimanDetail->subtotal = $pengirimanDetail->jumlah_dikirim * $hargaJualPerPcs;
        });
    }

    public function pengiriman(): BelongsTo
    {
        return $this->belongsTo(Pengiriman::class);
    }

    public function artikelVariant(): BelongsTo
    {
        return $this->belongsTo(ArtikelVariant::class, 'artikel_variant_id');
    }

    /**
     * Shortcut ke Artikel (induk) lewat varian -- lihat catatan sama di
     * ProduksiHarian::getArtikelAttribute().
     */
    public function getArtikelAttribute(): Artikel
    {
        return $this->artikelVariant->artikel;
    }

    public function pesananDetail(): BelongsTo
    {
        return $this->belongsTo(PesananDetail::class);
    }

    public function invoiceBrandDetails(): HasMany
    {
        return $this->hasMany(InvoiceBrandDetail::class, 'pengiriman_detail_id');
    }

    /**
     * Total qty dari baris pengiriman ini yang SUDAH masuk ke invoice manapun (bisa dicicil
     * di beberapa InvoiceBrand berbeda -- satu baris pengiriman tidak harus habis ditagih
     * sekaligus).
     */
    public function getSudahDitagihAttribute(): int
    {
        return (int) $this->invoiceBrandDetails()->sum('qty');
    }

    /**
     * DIUBAH untuk fitur Retur Barang: dulu jumlah_dikirim - sudah_ditagih (qty MENTAH dari
     * SUM(qty) InvoiceBrandDetail, TIDAK memperhitungkan retur), sekarang
     * jumlah_dikirim - SUM(qty_efektif) -- qty_efektif
     * (InvoiceBrandDetail::getQtyEfektifAttribute() = qty dikurangi qty_retur) supaya qty
     * yang diretur "kembali" jadi sisa yang bisa ditagih ulang (mis. ke periode berikutnya
     * atau brand lain), bukan dianggap terus "sudah ditagih" selamanya.
     *
     * getSudahDitagihAttribute() di atas TIDAK diubah/dihapus -- tetap merepresentasikan
     * qty ASLI yang pernah masuk invoice manapun (riwayat historis, TANPA memperhitungkan
     * retur), dipakai method LAIN yang memang butuh angka mentah itu (kalau ada). Method ini
     * (sisa_belum_ditagih) SENGAJA tidak lagi memanggil sudah_ditagih sama sekali -- dihitung
     * ulang langsung dari qty_efektif supaya jelas satu sumber angka yang benar-benar dipakai
     * untuk validasi "boleh ditagih berapa lagi".
     *
     * UNTUK InvoiceBrandDetail YANG BELUM PERNAH ADA RETUR (qty_retur = 0): qty_efektif =
     * qty, jadi SUM(qty_efektif) = SUM(qty) = sudah_ditagih persis seperti sebelumnya --
     * hasil method ini TIDAK BERUBAH SAMA SEKALI untuk pengiriman_detail tanpa retur (sudah
     * diverifikasi, lihat laporan verifikasi akhir).
     *
     * Tidak boleh negatif (dijaga di InvoiceBrandDetail::alasanTidakBisaDisimpan(), tapi
     * tetap di-max() di sini juga supaya angka yang ditampilkan tidak pernah minus -- catatan
     * yang sama seperti sebelum perubahan ini).
     */
    public function getSisaBelumDitagihAttribute(): int
    {
        $sudahDitagihEfektif = (int) $this->invoiceBrandDetails->sum(fn (InvoiceBrandDetail $detail): int => $detail->qty_efektif);

        return max(0, (int) $this->jumlah_dikirim - $sudahDitagihEfektif);
    }
}
