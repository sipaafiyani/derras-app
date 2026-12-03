<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Satu Pembayaran cuma boleh pakai SATU mode, tidak dicampur:
 * - 'per_item' (default): granular, lewat Repeater "Alokasi Pembayaran" -> membuat baris
 *   PembayaranDetail (pilih InvoiceBrandDetail spesifik + qty). nominal_langsung selalu null.
 * - 'nominal': bayar sejumlah nominal langsung ke tagihan, TANPA rincian per item sama
 *   sekali -- nominal_langsung terisi, TIDAK ADA PembayaranDetail dibuat untuk Pembayaran ini.
 */
class Pembayaran extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'pembayarans';

    protected $fillable = [
        'invoice_brand_id',
        'tagihan_brand_id',
        'mode',
        'nominal_langsung',
        'nomor_kwitansi',
        'tanggal_bayar',
        'metode_bayar',
        'bukti_transfer',
        'keterangan',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (Pembayaran $pembayaran) {
            $pembayaran->created_by ??= auth()->id();

            if (blank($pembayaran->nomor_kwitansi)) {
                $pembayaran->nomor_kwitansi = static::generateNomorKwitansi();
            }

            // Setiap Pembayaran WAJIB menyasar SATU target: invoice tunggal (invoice_brand_id,
            // alur LAMA) ATAU batch (tagihan_brand_id, alur BARU) -- tidak boleh keduanya
            // kosong (tidak menyasar apa-apa), dan tidak boleh keduanya terisi sekaligus
            // (ambigu, alokasi mana yang berlaku).
            if (blank($pembayaran->invoice_brand_id) && blank($pembayaran->tagihan_brand_id)) {
                throw new RuntimeException('Pembayaran wajib menyasar invoice_brand_id ATAU tagihan_brand_id.');
            }

            if (filled($pembayaran->invoice_brand_id) && filled($pembayaran->tagihan_brand_id)) {
                throw new RuntimeException('Pembayaran tidak boleh menyasar invoice_brand_id DAN tagihan_brand_id sekaligus.');
            }

            // Jaga integritas mode di level model (bukan cuma di form) -- kalau ada jalur
            // lain di masa depan yang tidak lewat PembayaranForm/PembayaranRelationManager
            // sama sekali (mis. seeder/tinker/API), dua mode tidak boleh tercampur.
            if ($pembayaran->mode === 'nominal') {
                if (blank($pembayaran->nominal_langsung) || (float) $pembayaran->nominal_langsung <= 0) {
                    throw new RuntimeException('Mode Nominal wajib mengisi nominal_langsung lebih dari 0.');
                }

                if (filled($pembayaran->invoice_brand_id)) {
                    // Alur LAMA -- menyasar 1 InvoiceBrand tunggal, TIDAK BERUBAH sama
                    // sekali dari sebelumnya.
                    $invoiceBrand = InvoiceBrand::find($pembayaran->invoice_brand_id);

                    if (! $invoiceBrand) {
                        throw new RuntimeException('Tagihan (invoice_brand) tidak ditemukan.');
                    }

                    // Backup validasi di level model -- lihat dokblok
                    // alasanTidakBisaDisimpanNominal(), pola sama persis dengan
                    // PembayaranDetail::alasanTidakBisaDisimpan() untuk Mode Per Item.
                    $alasan = static::alasanTidakBisaDisimpanNominal($invoiceBrand, (float) $pembayaran->nominal_langsung);

                    if ($alasan !== null) {
                        throw new RuntimeException($alasan);
                    }
                } else {
                    // Alur BARU -- menyasar 1 TagihanBrandRecord (batch beberapa invoice
                    // sekaligus), pola validasi sama persis (reuse
                    // alasanTidakBisaDisimpanNominalBatch()) cuma sumber "sisa"-nya beda.
                    $tagihanBrand = TagihanBrandRecord::find($pembayaran->tagihan_brand_id);

                    if (! $tagihanBrand) {
                        throw new RuntimeException('Tagihan (tagihan_brand) tidak ditemukan.');
                    }

                    $alasan = static::alasanTidakBisaDisimpanNominalBatch($tagihanBrand, (float) $pembayaran->nominal_langsung);

                    if ($alasan !== null) {
                        throw new RuntimeException($alasan);
                    }
                }
            } elseif (filled($pembayaran->nominal_langsung)) {
                // Mode 'per_item' -- nominal_langsung WAJIB null, proses tetap lewat
                // PembayaranDetail seperti sebelumnya (relationship Repeater 'details').
                throw new RuntimeException('Mode Per Item tidak boleh mengisi nominal_langsung.');
            }
        });

        // MENAMBAL BUG: sebelumnya Pembayaran Mode Nominal tingkat batch (tagihan_brand_id
        // terisi) TIDAK PERNAH membuat baris apa pun yang terhubung ke InvoiceBrand anggota
        // batch itu -- akibatnya InvoiceBrand::getTotalDibayarAttribute() untuk kelima
        // invoice anggota tetap 0 ("Belum Dibayar") padahal batch-nya sendiri sudah
        // "Lunas" (lihat App\Models\PembayaranBatchAlokasi). 'created' (BUKAN 'creating')
        // dipakai di sini -- alokasi butuh $pembayaran->id (FK pembayaran_id) yang baru
        // ada SETELAH baris ini benar-benar tersimpan.
        static::created(function (Pembayaran $pembayaran) {
            if ($pembayaran->mode === 'nominal' && filled($pembayaran->tagihan_brand_id) && blank($pembayaran->invoice_brand_id)) {
                static::alokasikanNominalBatchKeInvoice($pembayaran);
            }
        });
    }

    /**
     * Alokasikan nominal_langsung Pembayaran nominal-batch ini ke invoice-invoice anggota
     * batch, secara FIFO. TIDAK MENTOLERIR sisa -- kalau ada nominal yang tidak
     * tertampung, transaksi di-rollback & exception dilempar (jaring pengaman terakhir,
     * lihat dokblok alokasikanFifoKeAnggotaBatch()).
     *
     * Dipakai SATU-SATUNYA oleh static::created() di atas, untuk Pembayaran BARU (bukan
     * histori lama) -- guard di 'creating' (alasanTidakBisaDisimpanNominalBatch()) sudah
     * memastikan nominal TIDAK PERNAH melebihi sisa_tagihan seluruh anggota SEBELUM sampai
     * ke sini, jadi sisa harusnya memang selalu 0. Untuk backfill data HISTORIS yang bisa
     * saja overpay (mis. retur dicatat setelah dibayar, lihat App\Console\Commands\
     * BackfillPembayaranBatchAlokasi), gunakan alokasikanFifoKeAnggotaBatch() langsung
     * dengan $tolerirSisa=true, BUKAN method ini.
     */
    public static function alokasikanNominalBatchKeInvoice(Pembayaran $pembayaran): void
    {
        static::alokasikanFifoKeAnggotaBatch($pembayaran, tolerirSisa: false);
    }

    /**
     * Inti logic FIFO -- REUSE oleh DUA jalur: alokasikanNominalBatchKeInvoice() (live,
     * 'created' event Pembayaran baru) DAN App\Console\Commands\BackfillPembayaranBatchAlokasi
     * (histori lama). Invoice dengan tanggal_tagihan (lalu id sbg tie-breaker) TERLAMA
     * diprioritaskan duluan, persis kartu hutang fisik: bayar tagihan yang lebih dulu jatuh
     * tempo lebih dulu.
     *
     * sisa_tagihan tiap invoice dibaca dari InvoiceBrand::getSisaTagihanAttribute() SAAT
     * method ini berjalan -- SEBELUM baris PembayaranBatchAlokasi apa pun dibuat untuk
     * Pembayaran ini, jadi otomatis BELUM memperhitungkan alokasi dari Pembayaran ini
     * sendiri -- persis "sisa_tagihan SEBELUM pembayaran baru ini masuk perhitungan" yang
     * diminta, tanpa perlu logika pengecualian khusus.
     *
     * $tolerirSisa membedakan DUA perilaku SETELAH loop FIFO habis tapi masih ada nominal
     * tersisa (invoice anggota semuanya sudah lunas, tapi Pembayaran ini bayar lebih):
     * - false (default, dipakai jalur LIVE): TOLAK TOTAL -- seluruh transaksi (termasuk
     *   baris PembayaranBatchAlokasi yang sudah sempat dibuat di iterasi sebelumnya) di-
     *   ROLLBACK, exception dilempar. Ini murni JARING PENGAMAN TERAKHIR (seharusnya TIDAK
     *   PERNAH ke-trigger di jalur live, karena guard 'creating' -- alasanTidakBisaDisimpanNominalBatch()
     *   -- sudah menolak overpayment SEBELUM Pembayaran ini bahkan tersimpan) -- bukan
     *   pengganti validasi itu.
     * - true (dipakai backfill HISTORIS): TOLERANSI -- alokasi yang SUDAH dibuat (sampai
     *   sisa_tagihan seluruh anggota habis) TETAP disimpan, sisa yang tidak tertampung
     *   dikembalikan sebagai nilai balik (BUKAN exception) supaya caller (backfill command)
     *   bisa mencatatnya eksplisit (mis. ke kolom keterangan Pembayaran), bukan dibuang
     *   diam-diam atau dipaksa nyambung ke invoice manapun secara artifisial.
     *
     * @return float Nominal yang TIDAK berhasil dialokasikan (0.0 kalau semua nominal habis
     *         teralokasi, atau kalau $tolerirSisa=false method ini tidak akan pernah balik
     *         dengan nilai > 0 -- selalu throw duluan).
     */
    public static function alokasikanFifoKeAnggotaBatch(Pembayaran $pembayaran, bool $tolerirSisa): float
    {
        return DB::transaction(function () use ($pembayaran, $tolerirSisa): float {
            $tagihanBrand = TagihanBrandRecord::find($pembayaran->tagihan_brand_id);

            if (! $tagihanBrand) {
                throw new RuntimeException('Tagihan (tagihan_brand) tidak ditemukan saat mengalokasikan pembayaran batch.');
            }

            $anggota = $tagihanBrand->invoices()
                ->orderBy('invoice_brands.tanggal_tagihan')
                ->orderBy('invoice_brands.id')
                ->get();

            $sisaNominal = (float) $pembayaran->nominal_langsung;

            foreach ($anggota as $invoice) {
                if ($sisaNominal <= 0) {
                    break;
                }

                $sisaTagihanInvoice = $invoice->sisa_tagihan;

                if ($sisaTagihanInvoice <= 0) {
                    // Invoice ini sudah lunas duluan (lewat jalur lain, mis. Mode Per Item
                    // langsung ke invoice ini) -- lewati, lanjut ke invoice berikutnya.
                    continue;
                }

                $alokasiUntukInvoiceIni = min($sisaNominal, $sisaTagihanInvoice);

                PembayaranBatchAlokasi::create([
                    'pembayaran_id' => $pembayaran->id,
                    'invoice_brand_id' => $invoice->id,
                    'nominal' => $alokasiUntukInvoiceIni,
                ]);

                $sisaNominal -= $alokasiUntukInvoiceIni;
            }

            // round() ke 2 desimal supaya sisa pembulatan floating-point mikroskopis (mis.
            // 0.0000000001 dari pengurangan float berulang) tidak salah dianggap "ada sisa".
            $sisaDibulatkan = round($sisaNominal, 2);

            if ($sisaDibulatkan <= 0) {
                return 0.0;
            }

            if (! $tolerirSisa) {
                throw new RuntimeException(
                    'Nominal pembayaran batch tidak bisa dialokasikan sepenuhnya -- sisa Rp '
                    . number_format($sisaDibulatkan, 0, ',', '.')
                    . ' tidak tertampung di invoice anggota manapun. Ini seharusnya sudah dicegah'
                    . ' validasi sebelum simpan; kemungkinan ada perubahan data di antara validasi'
                    . ' dan alokasi (race condition) -- hubungi admin.'
                );
            }

            return $sisaDibulatkan;
        });
    }

    /**
     * Validasi overpayment Mode Nominal -- pola sama persis dengan
     * PembayaranDetail::alasanTidakBisaDisimpan() untuk Mode Per Item: dipakai DUA tempat
     * sekaligus (closure ->rule() di form Filament untuk pesan ramah SEBELUM submit, dan di
     * model event 'creating' di atas sebagai backup), satu jadi sumber kebenaran yang sama
     * untuk keduanya.
     *
     * $abaikanId disiapkan untuk skenario update ke depan (Pembayaran saat ini create-only/
     * immutable, sama seperti PembayaranDetail) -- supaya nominal_langsung LAMA baris ini
     * sendiri tidak ikut dihitung dobel kalau nanti dibutuhkan.
     *
     * @return string|null Pesan error kalau tidak valid, null kalau aman disimpan.
     */
    public static function alasanTidakBisaDisimpanNominal(
        InvoiceBrand $invoiceBrand,
        float $nominalLangsung,
        ?int $abaikanId = null,
    ): ?string {
        if ($nominalLangsung <= 0) {
            return 'Nominal harus lebih dari 0.';
        }

        // total_dibayar invoice ini SUDAH termasuk kontribusi Pembayaran manapun yang sudah
        // tersimpan (baik mode nominal maupun per_item) -- kalau $abaikanId diisi, kurangi
        // kontribusi baris nominal ITU SENDIRI dulu supaya tidak dihitung dobel saat
        // divalidasi ulang (pola sama dengan $abaikanId di
        // PembayaranDetail::alasanTidakBisaDisimpan()).
        $totalDibayarSaatIni = $invoiceBrand->total_dibayar;

        if ($abaikanId) {
            $nominalLamaBarisIni = (float) (static::query()->where('id', $abaikanId)->value('nominal_langsung') ?? 0);
            $totalDibayarSaatIni -= $nominalLamaBarisIni;
        }

        $sisaTagihan = max(0.0, (float) $invoiceBrand->total_nilai_tagihan - $totalDibayarSaatIni);

        if ($nominalLangsung > $sisaTagihan) {
            return 'Melebihi sisa tagihan. Sisa tagihan ' . $invoiceBrand->nomor_tagihan . ': Rp '
                . number_format($sisaTagihan, 0, ',', '.') . '.';
        }

        return null;
    }

    /**
     * Sama persis dengan alasanTidakBisaDisimpanNominal() di atas, cuma target validasinya
     * TagihanBrandRecord (batch beberapa invoice sekaligus) alih-alih 1 InvoiceBrand
     * tunggal -- dipakai utk Pembayaran yang menyasar tagihan_brand_id (alur BARU).
     *
     * @return string|null Pesan error kalau tidak valid, null kalau aman disimpan.
     */
    public static function alasanTidakBisaDisimpanNominalBatch(
        TagihanBrandRecord $tagihanBrand,
        float $nominalLangsung,
        ?int $abaikanId = null,
    ): ?string {
        if ($nominalLangsung <= 0) {
            return 'Nominal harus lebih dari 0.';
        }

        $totalDibayarSaatIni = $tagihanBrand->total_dibayar;

        if ($abaikanId) {
            $nominalLamaBarisIni = (float) (static::query()->where('id', $abaikanId)->value('nominal_langsung') ?? 0);
            $totalDibayarSaatIni -= $nominalLamaBarisIni;
        }

        $sisaTagihan = max(0.0, $tagihanBrand->total_tagihan_invoice - $totalDibayarSaatIni);

        if ($nominalLangsung > $sisaTagihan) {
            return 'Melebihi sisa tagihan batch. Sisa: Rp ' . number_format($sisaTagihan, 0, ',', '.') . '.';
        }

        return null;
    }

    /**
     * Generate nomor kwitansi format KWT/YYYY/MM/0001 -- persis pola yang sama dengan
     * InvoiceBrand::generateNomorTagihan() (urutan reset tiap bulan, dicari dari nomor
     * TERBESAR yang sudah ada untuk prefix bulan yang sama, bukan COUNT(*), supaya tetap
     * aman kalau ada baris yang pernah dihapus di tengah).
     */
    public static function generateNomorKwitansi(?Carbon $tanggal = null): string
    {
        $tanggal ??= now();
        $prefix = 'KWT/' . $tanggal->format('Y') . '/' . $tanggal->format('m') . '/';

        $nomorTerakhir = static::query()
            ->where('nomor_kwitansi', 'like', $prefix . '%')
            ->orderByDesc('nomor_kwitansi')
            ->value('nomor_kwitansi');

        $urutan = $nomorTerakhir
            ? ((int) substr($nomorTerakhir, strlen($prefix))) + 1
            : 1;

        return $prefix . str_pad((string) $urutan, 4, '0', STR_PAD_LEFT);
    }

    public function invoiceBrand(): BelongsTo
    {
        return $this->belongsTo(InvoiceBrand::class);
    }

    /**
     * TagihanBrandRecord (batch) yang dibayar Pembayaran ini -- lihat kolom tagihan_brand_id
     * di migration alter_pembayarans_add_tagihan_brand_id. Null utk Pembayaran LAMA (semua
     * masih mengacu ke invoice_brand_id tunggal seperti sebelumnya). invoice_brand_id &
     * tagihan_brand_id saling eksklusif -- persis SATU yang boleh terisi, dijaga di
     * booted() (creating) di atas. invoice_brand_id sengaja sudah dilonggarkan jadi
     * nullable (migration alter_pembayarans_and_details_relax_not_null_for_batch, atas
     * persetujuan eksplisit user) supaya Pembayaran murni level-batch (tanpa invoice
     * tunggal) benar-benar bisa dibuat.
     */
    public function tagihanBrand(): BelongsTo
    {
        return $this->belongsTo(TagihanBrandRecord::class, 'tagihan_brand_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(PembayaranDetail::class);
    }

    /**
     * PENAMBAHAN BARU -- alokasi FIFO ke invoice anggota batch, cuma relevan utk Pembayaran
     * Mode Nominal tingkat batch (tagihan_brand_id terisi). Lihat
     * App\Models\PembayaranBatchAlokasi.
     */
    public function batchAlokasi(): HasMany
    {
        return $this->hasMany(PembayaranBatchAlokasi::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * SENGAJA tidak ada kolom nominal_total statis di tabel -- selalu dihitung, supaya
     * tidak ada 2 sumber kebenaran yang bisa saling tidak sinkron. Sadar mode: Mode Nominal
     * langsung dari nominal_langsung (tidak punya baris PembayaranDetail sama sekali), Mode
     * Per Item tetap dari SUM(pembayaran_details.nominal_dibayar) seperti sebelumnya.
     */
    public function getTotalNominalAttribute(): float
    {
        if ($this->mode === 'nominal') {
            return (float) $this->nominal_langsung;
        }

        return (float) $this->details()->sum('nominal_dibayar');
    }

    /**
     * Mode Nominal tidak punya konsep qty sama sekali (bayar sejumlah nominal langsung,
     * bukan per-item) -- selalu 0 untuk mode ini, bukan bug.
     */
    public function getTotalQtyAttribute(): int
    {
        if ($this->mode === 'nominal') {
            return 0;
        }

        return (int) $this->details()->sum('qty_dibayar');
    }
}
