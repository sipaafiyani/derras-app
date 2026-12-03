<?php

namespace App\Console\Commands;

use App\Models\Pembayaran;
use App\Models\TagihanBrandRecord;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Backfill PembayaranBatchAlokasi untuk Pembayaran Mode Nominal tingkat batch yang SUDAH
 * ADA sebelum fitur ini dibangun -- Pembayaran::booted() 'created' cuma menangani baris
 * BARU ke depan, tidak retroaktif ke baris lama (lihat App\Models\PembayaranBatchAlokasi).
 *
 * Untuk SETIAP Pembayaran kandidat, dialokasikan FIFO NORMAL lewat
 * Pembayaran::alokasikanFifoKeAnggotaBatch($pembayaran, tolerirSisa: true) -- REUSE logic
 * INTI yang SAMA PERSIS dengan jalur live (Pembayaran baru), cuma beda di penanganan sisa
 * di akhir (lihat dokblok method itu):
 * - Kalau nominal HABIS teralokasi (termasuk kasus cicilan/pembayaran sebagian yang TIDAK
 *   melebihi sisa tagihan batch, mis. Batch #11 -- 2 pembayaran kecil terhadap tagihan
 *   besar) -- selesai, dicatat sebagai "berhasil".
 * - Kalau masih ada SISA setelah SELURUH invoice anggota batch lunas (nominal MELEBIHI
 *   total sisa tagihan batch, mis. Batch #18 -- kemungkinan besar akibat retur dicatat
 *   SETELAH pembayaran) -- sisa itu TETAP dialokasikan sebisa mungkin (bukan ditolak
 *   mentah), lalu bagian yang tidak tertampung DITULIS EKSPLISIT ke kolom keterangan
 *   Pembayaran itu (APPEND kalau sudah ada isi, bukan menimpa) -- TIDAK dibuang diam-diam,
 *   TIDAK juga dipaksa nyambung ke invoice manapun secara artifisial.
 *
 * --dry-run (DEFAULT): jalankan seluruh proses di dalam transaction lalu ROLLBACK di
 * akhir -- laporan lengkap tercetak, tapi database TIDAK berubah sama sekali.
 * --commit: proses yang SAMA persis, tapi di-COMMIT permanen di akhir.
 */
#[Signature('app:backfill-pembayaran-batch-alokasi {--commit : Eksekusi & simpan perubahan permanen (default: dry-run, transaksi di-rollback di akhir)}')]
#[Description('Backfill alokasi FIFO Pembayaran Mode Nominal batch lama ke invoice anggotanya (menambal bug status batch vs invoice tidak sinkron)')]
class BackfillPembayaranBatchAlokasi extends Command
{
    /** @var list<array{pembayaran_id: int, nomor_kwitansi: string, batch_id: int, brand: string, nominal: string, jumlah_invoice_dialokasikan: int}> */
    private array $berhasilPenuh = [];

    /** @var list<array{pembayaran_id: int, nomor_kwitansi: string, batch_id: int, brand: string, nominal: string, jumlah_invoice_dialokasikan: int, sisa_tidak_teralokasi: string}> */
    private array $berhasilSebagianDenganCatatan = [];

    private int $jumlahKandidat = 0;

    public function handle(): int
    {
        $commit = (bool) $this->option('commit');

        $this->line($commit
            ? '<fg=yellow;options=bold>=== MODE COMMIT -- perubahan akan disimpan PERMANEN ke database ===</>'
            : '<fg=cyan;options=bold>=== DRY RUN -- seluruh proses dijalankan lalu DI-ROLLBACK, database TIDAK berubah ===</>');

        // Transaction manual (bukan DB::transaction(closure)) -- pola sama persis dengan
        // MergeArtikelDuplikat, supaya mode dry-run bisa eksplisit rollback SETELAH laporan
        // sempat dicetak dari data yang masih ada di dalam transaksi.
        DB::beginTransaction();

        try {
            $this->prosesSemuaKandidat();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('GAGAL TOTAL, seluruh perubahan di-rollback: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->cetakRingkasan();

        if ($commit) {
            DB::commit();
            $this->info('Perubahan di atas sudah DI-COMMIT permanen ke database.');
        } else {
            DB::rollBack();
            $this->warn('Dry-run selesai -- SEMUA perubahan di atas sudah DI-ROLLBACK, database tidak berubah.');
            $this->warn('Kalau hasilnya sudah sesuai ekspektasi, jalankan ulang dengan --commit untuk benar-benar eksekusi.');
        }

        return self::SUCCESS;
    }

    private function prosesSemuaKandidat(): void
    {
        // Kandidat: Pembayaran Mode Nominal tingkat batch (tagihan_brand_id terisi) yang
        // BELUM punya baris PembayaranBatchAlokasi sama sekali -- whereDoesntHave() supaya
        // command ini aman dijalankan berkali-kali (idempotent), tidak akan memproses ulang
        // Pembayaran yang sudah pernah di-backfill (baik lewat run --commit sebelumnya,
        // maupun Pembayaran baru yang sudah dialokasikan otomatis lewat
        // Pembayaran::booted() 'created'). orderBy('id') -- proses Pembayaran TERLAMA
        // duluan, supaya kalau ada >1 Pembayaran nominal untuk batch yang SAMA (mis. Batch
        // #11), alokasinya berurutan sesuai kapan pembayaran itu benar-benar dicatat.
        $kandidatList = Pembayaran::query()
            ->where('mode', 'nominal')
            ->whereNotNull('tagihan_brand_id')
            ->whereNull('invoice_brand_id')
            ->whereDoesntHave('batchAlokasi')
            ->orderBy('id')
            ->get();

        $this->jumlahKandidat = $kandidatList->count();
        $this->line("Kandidat ditemukan: {$this->jumlahKandidat} Pembayaran Mode Nominal batch tanpa alokasi.");
        $this->newLine();

        foreach ($kandidatList as $pembayaran) {
            $this->prosesSatuKandidat($pembayaran);
        }
    }

    private function prosesSatuKandidat(Pembayaran $pembayaran): void
    {
        // TagihanBrandRecord::find() (BUKAN $pembayaran->tagihanBrand) -- selalu baca data
        // TERKINI, pola sama dengan seluruh ::find() lain di project ini yang menghindari
        // relasi yang mungkin sudah di-cache basi.
        $tagihanBrand = TagihanBrandRecord::find($pembayaran->tagihan_brand_id);
        $namaBrand = $tagihanBrand?->brand->nama_brand ?? '(batch tidak ditemukan)';
        $nominalDibayar = (float) $pembayaran->nominal_langsung;

        // tolerirSisa: true -- FIFO dijalankan SAMA seperti jalur live, tapi kalau masih
        // ada sisa setelah SELURUH anggota batch lunas, method ini BALIK nilai sisanya
        // (bukan throw) supaya bisa dicatat eksplisit di bawah.
        $sisaTidakTeralokasi = Pembayaran::alokasikanFifoKeAnggotaBatch($pembayaran, tolerirSisa: true);

        $jumlahInvoiceDialokasikan = $pembayaran->batchAlokasi()->count();

        if ($sisaTidakTeralokasi <= 0) {
            $this->berhasilPenuh[] = [
                'pembayaran_id' => $pembayaran->id,
                'nomor_kwitansi' => $pembayaran->nomor_kwitansi,
                'batch_id' => $pembayaran->tagihan_brand_id,
                'brand' => $namaBrand,
                'nominal' => number_format($nominalDibayar, 0, ',', '.'),
                'jumlah_invoice_dialokasikan' => $jumlahInvoiceDialokasikan,
            ];

            return;
        }

        // Ada sisa -- seluruh invoice anggota batch sudah lunas tapi nominal masih lebih.
        // Catat EKSPLISIT ke keterangan (APPEND kalau sudah ada isi, JANGAN menimpa).
        $catatan = 'Kelebihan bayar Rp ' . number_format($sisaTidakTeralokasi, 0, ',', '.')
            . ' tidak teralokasi ke invoice manapun — kemungkinan akibat penyesuaian retur'
            . ' setelah pembayaran dicatat. Backfill otomatis pada '
            . now()->translatedFormat('d M Y') . '.';

        $keteranganLama = trim((string) $pembayaran->keterangan);
        $pembayaran->keterangan = $keteranganLama === '' ? $catatan : $keteranganLama . "\n\n" . $catatan;
        $pembayaran->save();

        $this->berhasilSebagianDenganCatatan[] = [
            'pembayaran_id' => $pembayaran->id,
            'nomor_kwitansi' => $pembayaran->nomor_kwitansi,
            'batch_id' => $pembayaran->tagihan_brand_id,
            'brand' => $namaBrand,
            'nominal' => number_format($nominalDibayar, 0, ',', '.'),
            'jumlah_invoice_dialokasikan' => $jumlahInvoiceDialokasikan,
            'sisa_tidak_teralokasi' => number_format($sisaTidakTeralokasi, 0, ',', '.'),
        ];
    }

    private function cetakRingkasan(): void
    {
        $this->newLine();
        $this->line('<fg=cyan;options=bold>=== RINGKASAN ===</>');
        $this->line("Kandidat diproses : {$this->jumlahKandidat}");
        $this->line('Berhasil dialokasikan PENUH (nominal habis, tidak ada sisa) : ' . count($this->berhasilPenuh));
        $this->line('Berhasil SEBAGIAN + kelebihan dicatat di keterangan : ' . count($this->berhasilSebagianDenganCatatan));

        $this->newLine();

        if ($this->berhasilPenuh === []) {
            $this->info('Tidak ada Pembayaran yang teralokasi penuh tanpa sisa.');
        } else {
            $this->info('Berhasil dialokasikan PENUH (' . count($this->berhasilPenuh) . '):');
            $this->table(
                ['Pembayaran ID', 'No. Kwitansi', 'Batch #', 'Brand', 'Nominal', 'Jumlah Invoice Dialokasikan'],
                array_map(fn (array $r): array => [
                    $r['pembayaran_id'],
                    $r['nomor_kwitansi'],
                    $r['batch_id'],
                    $r['brand'],
                    'Rp ' . $r['nominal'],
                    $r['jumlah_invoice_dialokasikan'],
                ], $this->berhasilPenuh),
            );
        }

        $this->newLine();

        if ($this->berhasilSebagianDenganCatatan === []) {
            $this->info('Tidak ada Pembayaran dengan kelebihan bayar.');
        } else {
            $this->warn('Berhasil SEBAGIAN, kelebihan dicatat di keterangan (' . count($this->berhasilSebagianDenganCatatan) . '):');
            $this->table(
                ['Pembayaran ID', 'No. Kwitansi', 'Batch #', 'Brand', 'Nominal Dibayar', 'Jumlah Invoice Dialokasikan', 'Sisa Tidak Teralokasi (dicatat)'],
                array_map(fn (array $r): array => [
                    $r['pembayaran_id'],
                    $r['nomor_kwitansi'],
                    $r['batch_id'],
                    $r['brand'],
                    'Rp ' . $r['nominal'],
                    $r['jumlah_invoice_dialokasikan'],
                    'Rp ' . $r['sisa_tidak_teralokasi'],
                ], $this->berhasilSebagianDenganCatatan),
            );
            $this->warn('Sisa di atas TIDAK dialokasikan ke invoice manapun -- tercatat eksplisit di kolom keterangan Pembayaran terkait (lihat tabel), TIDAK dibuang diam-diam.');
        }
    }
}
