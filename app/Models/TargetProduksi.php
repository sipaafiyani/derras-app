<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class TargetProduksi extends Model
{
    // Deklarasi eksplisit -- lihat catatan di SubkontraktorArtikelHarga::$table.
    protected $table = 'target_produksis';

    // 'sumber' & 'status' bukan DB enum -- nilai valid divalidasi di level aplikasi (form),
    // sama seperti pola status di Pegawai/TagihanBrandRecord/PeriodeGaji:
    // sumber: 'otomatis_pesanan' | 'manual'
    // status: 'aktif' | 'selesai'
    protected $fillable = [
        'artikel_variant_id',
        'jumlah_target',
        'sumber',
        'pesanan_id',
        'status',
        'catatan',
    ];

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

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class);
    }

    public function produksiHarians(): HasMany
    {
        return $this->hasMany(ProduksiHarian::class);
    }

    public function produksiEksternals(): HasMany
    {
        return $this->hasMany(ProduksiEksternal::class);
    }

    /**
     * Jumlah pcs yang sudah dikerjakan untuk target ini, dari produksi harian (pegawai)
     * maupun produksi eksternal (subkontraktor) yang ditandai ke target ini.
     *
     * Sengaja SELALU dihitung ulang lewat SUM query (bukan kolom tersimpan/cache) --
     * lihat catatan race-condition di updateStatusOtomatis().
     */
    public function getJumlahTerpenuhiAttribute(): int
    {
        $dariPegawai = (int) $this->produksiHarians()->sum('jumlah_pcs');
        $dariSubkontraktor = (int) $this->produksiEksternals()->sum('jumlah_pcs');

        return $dariPegawai + $dariSubkontraktor;
    }

    /**
     * Sisa target, tidak boleh negatif (kalau produksi yang ditandai ke sini melebihi
     * target, sisa ditampilkan 0, bukan minus).
     */
    public function getSisaTargetAttribute(): int
    {
        return max(0, $this->jumlah_target - $this->jumlah_terpenuhi);
    }

    /**
     * Evaluasi ulang status berdasarkan jumlah_terpenuhi TERKINI (dua arah, bukan cuma
     * naik ke 'selesai' -- juga turun balik ke 'aktif' kalau jumlah_terpenuhi jadi kurang
     * dari jumlah_target lagi, mis. produksi yang menyumbang ke sini dihapus/dikurangi/
     * dipindah ke target lain).
     *
     * Dipanggil dari model event 'created'/'updated'/'deleted' di ProduksiHarian &
     * ProduksiEksternal (bukan dari sini) -- TargetProduksi sendiri tidak tahu kapan ada
     * produksi yang menunjuk/berhenti menunjuk ke dirinya, jadi listener-nya harus di
     * kedua model produksi itu.
     *
     * Query update di-skip kalau status hasil evaluasi ulang SAMA dengan status saat ini
     * (hindari write sia-sia) -- tapi evaluasi logic-nya (jumlah_terpenuhi vs jumlah_target)
     * tetap selalu jalan penuh setiap dipanggil, tidak di-short-circuit berdasarkan status
     * lama. Aman dari race condition: jumlah_terpenuhi selalu dihitung ulang lewat SUM
     * query (bukan kolom tersimpan/cache), jadi setiap pemanggilan menurunkan status dari
     * data ter-commit terbaru, bukan dari state yang mungkin sudah basi.
     */
    public function updateStatusOtomatis(): void
    {
        $statusBaru = $this->jumlah_terpenuhi >= $this->jumlah_target ? 'selesai' : 'aktif';

        if ($statusBaru === $this->status) {
            return;
        }

        $this->status = $statusBaru;
        $this->save();
    }

    /**
     * Estimasi kebutuhan bahan baku untuk memenuhi jumlah_target, berdasarkan
     * ArtikelBahan (perkiraan_pemakaian_per_pcs) milik artikel target ini.
     *
     * Bahan yang belum punya perkiraan_pemakaian_per_pcs TETAP ikut di collection ini
     * (supaya kelihatan lengkap bahan apa saja yang dipakai artikel ini), tapi
     * estimasi_dibutuhkan-nya null dan ada_perkiraan false -- bukan dihitung sebagai 0.
     *
     * @return Collection<int, object{nama_bahan: string, satuan: string, estimasi_dibutuhkan: float|null, ada_perkiraan: bool, sisa_stok: float}>
     */
    public function getEstimasiBahanDibutuhkan(): Collection
    {
        // Resep bahan baku (ArtikelBahan) tetap di level Artikel, tidak dipecah per ukuran
        // -- diambil lewat artikel_id milik varian target ini.
        return ArtikelBahan::query()
            ->where('artikel_id', $this->artikelVariant->artikel_id)
            ->with('bahan')
            ->get()
            ->map(function (ArtikelBahan $artikelBahan): object {
                $bahan = $artikelBahan->bahan;
                $perkiraan = $artikelBahan->perkiraan_pemakaian_per_pcs;
                $adaPerkiraan = $perkiraan !== null;

                return (object) [
                    'nama_bahan' => $bahan->nama_bahan,
                    'satuan' => $bahan->satuan,
                    'estimasi_dibutuhkan' => $adaPerkiraan ? (float) $perkiraan * $this->jumlah_target : null,
                    'ada_perkiraan' => $adaPerkiraan,
                    'sisa_stok' => $bahan->sisa_stok,
                ];
            });
    }

    /**
     * Cek apakah target ini masih dipakai di tabel lain lewat foreign key
     * target_produksi_id. Kalau masih, target TIDAK BOLEH dihapus -- MySQL akan menolak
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

        if (empty($bagianTerpakai)) {
            return null;
        }

        return 'Target produksi untuk "' . $this->artikel->nama_artikel . '" masih punya data '
            . implode(', ', $bagianTerpakai) . ' terkait, jadi tidak bisa dihapus. Hapus/pindahkan data tersebut dulu.';
    }

    /**
     * Varian artikel (warna+ukuran) yang kekurangan produksi dibanding permintaan pesanan
     * aktif: total PesananDetail.jumlah_dipesan dari Pesanan non-selesai (status !=
     * 'selesai', kolom tersimpan -- BUKAN Pesanan::getStatusOtomatis() yang murni kalkulasi
     * dan tidak otomatis sinkron dengan kolom status) dikurangi ArtikelVariant::sisa_stok,
     * cuma yang > 0. Dihitung PER VARIAN (bukan lagi per artikel) karena stok/produksi/
     * pesanan sekarang dilacak sampai level warna+ukuran, bukan cuma artikel. Dipakai oleh
     * action "Buat dari Kebutuhan Produksi" di ListTargetProduksis.
     *
     * pesanan_id per baris: kalau kekurangan varian ini berasal dari SATU pesanan saja,
     * pesanan_id itu yang dipakai. Kalau berasal dari GABUNGAN beberapa pesanan sekaligus,
     * pesanan_id dibiarkan null -- lebih jujur daripada menautkan ke satu pesanan secara
     * sewenang-wenang padahal target ini sebenarnya mewakili permintaan gabungan (lihat
     * laporan keputusan desain terkait ini).
     *
     * @return Collection<int, object{artikel_variant_id: int, nama_lengkap: string, kekurangan: int, pesanan_id: int|null}>
     */
    public static function getArtikelKekuranganProduksi(): Collection
    {
        return ArtikelVariant::query()
            ->with('artikel')
            ->withSum(['pesananDetails as total_dipesan' => function ($query) {
                $query->whereHas('pesanan', fn ($q) => $q->where('status', '!=', 'selesai'));
            }], 'jumlah_dipesan')
            ->get()
            ->map(function (ArtikelVariant $variant): ?object {
                $totalDipesan = (float) ($variant->total_dipesan ?? 0);
                $kekurangan = $totalDipesan - $variant->sisa_stok;

                if ($kekurangan <= 0) {
                    return null;
                }

                $pesananIds = PesananDetail::query()
                    ->where('artikel_variant_id', $variant->id)
                    ->whereHas('pesanan', fn ($q) => $q->where('status', '!=', 'selesai'))
                    ->pluck('pesanan_id')
                    ->unique();

                return (object) [
                    'artikel_variant_id' => $variant->id,
                    'nama_lengkap' => $variant->nama_lengkap,
                    'kekurangan' => (int) ceil($kekurangan),
                    'pesanan_id' => $pesananIds->count() === 1 ? $pesananIds->first() : null,
                ];
            })
            ->filter()
            ->values();
    }
}
