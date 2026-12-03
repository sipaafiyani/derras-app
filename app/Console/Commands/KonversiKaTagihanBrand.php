<?php

namespace App\Console\Commands;

use App\Models\InvoiceBrand;
use App\Models\Pembayaran;
use App\Models\TagihanBrandInvoice;
use App\Models\TagihanBrandRecord;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Konversi InvoiceBrand LAMA (belum pernah dikumpulkan ke TagihanBrandRecord manapun) ke
 * sistem batch BARU -- satu TagihanBrandRecord baru dibuat per brand, berisi SEMUA invoice
 * brand itu yang belum ditagih, lalu Pembayaran lama yang mengacu ke invoice-invoice itu
 * di-LINK (bukan dipindah) ke TagihanBrandRecord itu lewat tagihan_brand_id.
 *
 * HANYA melakukan INSERT (TagihanBrandRecord, TagihanBrandInvoice) dan UPDATE kolom
 * tagihan_brand_id (Pembayaran) -- TIDAK PERNAH DELETE apapun, dan TIDAK menyentuh kolom
 * lain yang sudah ada (invoice_brand_id Pembayaran TETAP ADA, hanya tagihan_brand_id yang
 * ditambahkan di sampingnya).
 *
 * --dry-run (DEFAULT): cuma tampilkan rencana konversi, TIDAK ada perubahan apapun ke DB
 * (blok mutasi di-skip total, bahkan tidak dibungkus transaction karena memang tidak pernah
 * dijalankan). --commit: eksekusi sungguhan.
 */
#[Signature('app:konversi-tagihan-brand {--dry-run : Tampilkan rencana tanpa eksekusi (default kalau --commit tidak diberikan)} {--commit : Benar-benar eksekusi konversi}')]
#[Description('Konversi invoice_brands dan pembayarans lama ke sistem TagihanBrandRecord (batch) baru')]
class KonversiKaTagihanBrand extends Command
{
    public function handle(): int
    {
        // --dry-run itu DEFAULT -- cuma --commit eksplisit yang benar-benar eksekusi. Ini
        // sengaja dibalik dari "harus ketik --dry-run supaya aman" (rawan lupa) jadi "harus
        // ketik --commit supaya beneran jalan" (aman by default).
        $commit = (bool) $this->option('commit');

        $this->line($commit
            ? '<fg=yellow;options=bold>=== MODE COMMIT -- perubahan akan disimpan PERMANEN ===</>'
            : '<fg=cyan;options=bold>=== DRY RUN -- HANYA menampilkan rencana, TIDAK ada perubahan ke database ===</>');

        // 1. Cari semua invoice yang belum masuk ke tagihan_brand_invoices manapun.
        $invoicesBelumDiTagih = InvoiceBrand::whereDoesntHave('tagihanBrandInvoice')
            ->with(['brand', 'pembayarans'])
            ->get();

        if ($invoicesBelumDiTagih->isEmpty()) {
            $this->info('Tidak ada invoice yang perlu dikonversi.');

            return self::SUCCESS;
        }

        $this->info("Ditemukan {$invoicesBelumDiTagih->count()} invoice belum ditagih:");

        // 2. Kelompokkan per brand.
        $grouped = $invoicesBelumDiTagih->groupBy('brand_id');

        $jumlahPembayaranDilink = 0;

        foreach ($grouped as $brandId => $invoices) {
            $brand = $invoices->first()->brand;
            $this->line("  Brand [{$brand->nama_brand}]: {$invoices->count()} invoice");

            foreach ($invoices as $inv) {
                $totalInvoiceIni = (float) $inv->total_nilai_tagihan;
                $this->line("    - {$inv->nomor_tagihan} | tanggal_tagihan: {$inv->tanggal_tagihan} | Rp " . number_format($totalInvoiceIni, 0, ',', '.'));
            }

            if (! $commit) {
                continue;
            }

            DB::transaction(function () use ($brandId, $invoices, $brand, &$jumlahPembayaranDilink) {
                // 3. Buat satu TagihanBrandRecord (batch) untuk semua invoice brand ini.
                // total_tagihan diisi 0 dulu -- dihitung ulang & disinkronkan ke nilai
                // SEBENARNYA di langkah 6 (setelah invoice-invoice-nya ditautkan), BUKAN
                // dibiarkan 0 selamanya (kolom itu tetap kolom asli tersimpan, dibaca
                // langsung oleh kode lain -- lihat dokblok TagihanBrandRecord).
                $tagihan = TagihanBrandRecord::create([
                    'brand_id' => $brandId,
                    'tanggal_buat' => now()->toDateString(),
                    // tanggal_mulai/tanggal_selesai SENGAJA dibiarkan null utk baris hasil
                    // konversi (baris "batch invoice", beda dari baris "rekap periode" lama).
                    'total_tagihan' => 0,
                    'status' => 'belum_dibayar',
                ]);

                // 4. Link semua invoice ke TagihanBrandRecord ini.
                foreach ($invoices as $inv) {
                    TagihanBrandInvoice::create([
                        'tagihan_brand_id' => $tagihan->id,
                        'invoice_brand_id' => $inv->id,
                    ]);

                    // 5. Link Pembayaran lama yang mengacu ke invoice ini -- UPDATE murni
                    // (bukan Eloquent save(), supaya tidak memicu ulang model event
                    // 'creating' yang tidak relevan di sini), invoice_brand_id LAMA
                    // dibiarkan apa adanya (TIDAK dihapus/diubah), cuma menambahkan
                    // tagihan_brand_id di sampingnya sebagai penanda "sudah masuk batch
                    // ini juga".
                    $jumlahPembayaranDilink += Pembayaran::where('invoice_brand_id', $inv->id)
                        ->whereNull('tagihan_brand_id')
                        ->update(['tagihan_brand_id' => $tagihan->id]);
                }

                // 6. Sinkronkan kolom asli total_tagihan/status ke nilai SEBENARNYA sekarang
                // (setelah invoice & pembayaran ter-link) -- pakai accessor BARU
                // (total_tagihan_invoice/status_otomatis), lalu petakan status_otomatis
                // ('belum'|'sebagian'|'lunas') ke VOKABULARI LAMA kolom status
                // ('belum_dibayar'|'lunas', tidak ada konsep "sebagian" di sistem lama) --
                // supaya kode LAMA manapun yang masih baca $record->status langsung (bukan
                // lewat accessor baru) tetap dapat nilai yang valid & konsisten, bukan
                // vokabulari baru yang tidak mereka kenal.
                $tagihan->refresh();
                $totalSebenarnya = $tagihan->total_tagihan_invoice;
                $statusLama = $tagihan->status_otomatis === 'lunas' ? 'lunas' : 'belum_dibayar';

                $tagihan->update([
                    'total_tagihan' => $totalSebenarnya,
                    'status' => $statusLama,
                ]);

                $this->info("  → TagihanBrandRecord #{$tagihan->id} dibuat untuk brand [{$brand->nama_brand}] (total Rp " . number_format($totalSebenarnya, 0, ',', '.') . ')');
            });
        }

        // 7. Laporan akhir.
        $this->newLine();
        $this->info('=== HASIL ===');
        $this->info('Kelompok brand: ' . $grouped->count());
        $this->info('Invoice ' . ($commit ? 'dikonversi' : 'AKAN dikonversi') . ': ' . $invoicesBelumDiTagih->count());

        if ($commit) {
            $this->info("Baris Pembayaran di-link ke tagihan_brand_id: {$jumlahPembayaranDilink}");
        } else {
            $this->warn('Dry-run selesai -- TIDAK ADA perubahan ke database. Jalankan ulang dengan --commit untuk benar-benar eksekusi.');
        }

        return self::SUCCESS;
    }
}
