<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\InvoiceBrand;
use App\Models\InvoiceBrandDetail;
use App\Models\Pembayaran;
use App\Models\PembayaranDetail;
use App\Models\Pengiriman;
use App\Models\PengirimanDetail;
use App\Models\TagihanBrandInvoice;
use App\Models\TagihanBrandRecord;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Hapus SELURUH data transaksional milik satu brand (untuk pembersihan data testing),
 * KECUALI data master Artikel/ArtikelVariant/Warna/Ukuran/brand itu sendiri -- semuanya
 * tetap dipertahankan supaya brand bisa langsung dipakai lagi untuk data production nanti.
 *
 * TEMUAN STRUKTUR tagihan_brands (yang diminta dicek sebelum command ini dibuat):
 * - Tabel ini (model TagihanBrandRecord) SELALU single-brand, ditandai oleh kolom brand_id
 *   miliknya SENDIRI (NOT NULL) -- BUKAN diturunkan dari invoice-invoice yang tergabung.
 * - Dikonfirmasi di 3 lapis: (1) constraint kolom brand_id NOT NULL di DB, (2) SEMUA jalur
 *   kode yang membuat/mengisi batch (TagihanBrandRecordForm::invoice_ids -- opsinya
 *   difilter ->where('brand_id', $get('brand_id')) SAMA PERSIS dengan brand_id batch itu
 *   sendiri; KonversiKaTagihanBrand -- groupBy('brand_id') SEBELUM membuat batch) tidak
 *   pernah bisa menghasilkan batch lintas-brand, (3) dicek langsung ke data production
 *   sungguhan (3 baris tagihan_brands yang ada, brand_id-nya SAMA PERSIS dengan brand_id
 *   semua invoice yang tergabung di masing-masing, 0 mismatch).
 * - Tabel yang SAMA PERSIS ini ("tagihan_brands") juga menyimpan baris sistem LAMA
 *   ("rekap periode", tanggal_buat NULL) -- yang di permintaan awal disebut sebagai item
 *   #6 "tagihan_batch" dan #7 "tagihan_brand sistem lama" itu SATU TABEL FISIK YANG SAMA,
 *   bukan dua tabel terpisah. Command ini menghapus SEMUA baris tagihan_brands milik brand
 *   ini (brand_id = brand target) dalam SATU langkah, otomatis mencakup baik baris batch
 *   BARU maupun baris rekap LAMA sekaligus.
 * - Kesimpulan: AMAN menghapus SELURUH baris tagihan_brands milik brand ini (bukan cuma
 *   baris pivot-nya) -- tetap ada pengecekan invariant eksplisit di runtime (lihat
 *   assertTidakAdaTagihanBatchLintasBrand()) sebagai jaring pengaman kalau suatu saat
 *   asumsi ini ternyata dilanggar oleh data yang tidak terduga.
 *
 * Urutan hapus mengikuti dependency foreign key (child dulu, parent belakangan) --
 * SEDIKIT beda urutan dari permintaan awal (pivot tagihan_brand_invoices dipindah lebih
 * awal, sebelum InvoiceBrand/TagihanBrandRecord dihapus) supaya jumlah yang dilaporkan per
 * tabel akurat -- kalau InvoiceBrand dihapus duluan, baris pivotnya ikut cascade otomatis
 * lewat FK (cascadeOnDelete), dan penghapusan eksplisit pivot sesudahnya akan melaporkan 0
 * baris padahal sebenarnya sudah terhapus lebih dulu secara implisit.
 */
#[Signature('app:hapus-data-brand {brand_id_or_nama} {--dry-run=1} {--force}')]
#[Description('Hapus SEMUA data transaksional (invoice, pembayaran, tagihan, pengiriman) milik satu brand -- Artikel/ArtikelVariant TETAP dipertahankan. Default dry-run.')]
class HapusDataBrand extends Command
{
    public function handle(): int
    {
        $brand = $this->cariBrand();

        if (! $brand) {
            return self::FAILURE;
        }

        $dryRun = $this->option('dry-run') !== '0';
        $force = (bool) $this->option('force');

        $ids = $this->kumpulkanIdTerkait($brand);

        if (! $this->pastikanTidakAdaTagihanBatchLintasBrand($brand, $ids)) {
            return self::FAILURE;
        }

        $ringkasan = $this->ringkasanJumlah($ids);
        $total = array_sum($ringkasan);

        $this->line("Brand: \"{$brand->nama_brand}\" (id={$brand->id})");
        $this->table(['Jenis Data', 'Jumlah Record'], collect($ringkasan)->map(fn ($jumlah, $label) => [$label, $jumlah])->values()->all());
        $this->line("Total: {$total} record.");
        $this->newLine();
        $this->comment('Data master TIDAK disentuh: Artikel, ArtikelVariant, Warna, Ukuran, dan brand "' . $brand->nama_brand . '" itu sendiri.');

        if ($dryRun) {
            $this->newLine();
            $this->warn('Mode DRY-RUN -- TIDAK ADA data yang dihapus. Jalankan dengan --dry-run=0 --force untuk benar-benar eksekusi.');

            return self::SUCCESS;
        }

        if (! $force) {
            $this->newLine();
            $this->error('Eksekusi (--dry-run=0) ditolak tanpa --force. Sertakan --force secara eksplisit kalau memang yakin.');

            return self::FAILURE;
        }

        if ($total === 0) {
            $this->info('Tidak ada data transaksional untuk dihapus.');

            return self::SUCCESS;
        }

        $this->newLine();

        if (! $this->confirm(
            "Anda akan menghapus PERMANEN {$total} record transaksional milik brand \"{$brand->nama_brand}\". Tindakan ini TIDAK BISA dibatalkan. Lanjutkan?",
            false,
        )) {
            $this->warn('Dibatalkan, tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $ketikUlang = $this->ask("Untuk konfirmasi akhir, ketik ulang persis nama brand (\"{$brand->nama_brand}\")");

        if ($ketikUlang !== $brand->nama_brand) {
            $this->error('Nama yang diketik tidak cocok. Dibatalkan, tidak ada yang dihapus.');

            return self::FAILURE;
        }

        return $this->eksekusiHapus($brand, $ids);
    }

    private function cariBrand(): ?Brand
    {
        $arg = $this->argument('brand_id_or_nama');

        $brand = is_numeric($arg)
            ? Brand::find((int) $arg)
            : Brand::where('nama_brand', $arg)->first();

        if (! $brand) {
            $this->error("Brand \"{$arg}\" tidak ditemukan (dicoba sebagai ID maupun nama persis). Tidak ada yang dihapus.");
        }

        return $brand;
    }

    /**
     * Kumpulkan SEMUA ID baris yang termasuk scope brand ini, lewat Model::find()-style
     * query fresh (bukan cache relasi) -- dipanggil SEKALI di awal, hasilnya dipakai
     * konsisten untuk laporan dry-run MAUPUN eksekusi beneran, supaya angka yang
     * ditampilkan di preview dijamin sama persis dengan yang benar-benar dihapus.
     *
     * @return array<string, \Illuminate\Support\Collection<int, int>>
     */
    private function kumpulkanIdTerkait(Brand $brand): array
    {
        $invoiceBrandIds = InvoiceBrand::where('brand_id', $brand->id)->pluck('id');
        $invoiceBrandDetailIds = InvoiceBrandDetail::whereIn('invoice_brand_id', $invoiceBrandIds)->pluck('id');
        $tagihanBrandIds = TagihanBrandRecord::where('brand_id', $brand->id)->pluck('id');

        $tagihanBrandInvoiceIds = TagihanBrandInvoice::where(
            fn ($q) => $q->whereIn('tagihan_brand_id', $tagihanBrandIds)->orWhereIn('invoice_brand_id', $invoiceBrandIds),
        )->pluck('id');

        $pembayaranIds = Pembayaran::where(
            fn ($q) => $q->whereIn('invoice_brand_id', $invoiceBrandIds)->orWhereIn('tagihan_brand_id', $tagihanBrandIds),
        )->pluck('id');

        // pembayaran_details.pembayaran_id NOT NULL & selalu menunjuk ke SATU Pembayaran --
        // begitu $pembayaranIds sudah pasti scoped ke brand ini, SEMUA baris detail milik
        // pembayaran-pembayaran itu otomatis ikut scoped juga, apa pun isi
        // invoice_brand_detail_id/invoice_brand_id-nya sendiri. Cukup 1 whereIn, tidak
        // perlu whereIn tambahan ke invoice_brand_detail_id/invoice_brand_id.
        $pembayaranDetailIds = PembayaranDetail::whereIn('pembayaran_id', $pembayaranIds)->pluck('id');

        $pengirimanIds = Pengiriman::where('brand_id', $brand->id)->pluck('id');
        $pengirimanDetailIds = PengirimanDetail::whereIn('pengiriman_id', $pengirimanIds)->pluck('id');

        return [
            'InvoiceBrand' => $invoiceBrandIds,
            'InvoiceBrandDetail' => $invoiceBrandDetailIds,
            'TagihanBrandRecord (tagihan_batch + tagihan_brand lama)' => $tagihanBrandIds,
            'TagihanBrandInvoice (pivot batch<->invoice)' => $tagihanBrandInvoiceIds,
            'Pembayaran' => $pembayaranIds,
            'PembayaranDetail' => $pembayaranDetailIds,
            'Pengiriman' => $pengirimanIds,
            'PengirimanDetail' => $pengirimanDetailIds,
        ];
    }

    /**
     * Jaring pengaman runtime -- lihat dokblok kelas ini soal kenapa asumsi "1 batch = 1
     * brand" ini sudah dikonfirmasi berkali-kali, tapi tetap diverifikasi ULANG di sini
     * pada data SEBENARNYA sebelum eksekusi, bukan cuma diasumsikan berdasarkan analisis
     * kode semata. Kalau ternyata ada batch milik brand ini yang berisi invoice brand LAIN
     * (atau sebaliknya), seluruh proses DIBATALKAN TOTAL -- lebih baik gagal aman daripada
     * berisiko ikut menghapus/merusak data milik brand lain.
     */
    private function pastikanTidakAdaTagihanBatchLintasBrand(Brand $brand, array $ids): bool
    {
        $bermasalah = TagihanBrandInvoice::whereIn('tagihan_brand_invoices.id', $ids['TagihanBrandInvoice (pivot batch<->invoice)'])
            ->join('tagihan_brands', 'tagihan_brands.id', '=', 'tagihan_brand_invoices.tagihan_brand_id')
            ->join('invoice_brands', 'invoice_brands.id', '=', 'tagihan_brand_invoices.invoice_brand_id')
            ->whereColumn('tagihan_brands.brand_id', '!=', 'invoice_brands.brand_id')
            ->exists();

        if (! $bermasalah) {
            return true;
        }

        $this->error(
            "Ditemukan Tagihan Batch yang menggabungkan invoice dari brand LAIN dengan brand \"{$brand->nama_brand}\" -- "
            . 'proses DIBATALKAN demi keamanan data brand lain. Ini melanggar asumsi "1 batch = 1 brand" yang jadi dasar '
            . 'command ini, butuh penanganan manual/investigasi lebih lanjut sebelum bisa lanjut.'
        );

        return false;
    }

    /**
     * @param  array<string, \Illuminate\Support\Collection<int, int>>  $ids
     * @return array<string, int>
     */
    private function ringkasanJumlah(array $ids): array
    {
        return array_map(fn ($collection) => $collection->count(), $ids);
    }

    /**
     * @param  array<string, \Illuminate\Support\Collection<int, int>>  $ids
     */
    private function eksekusiHapus(Brand $brand, array $ids): int
    {
        $terhapus = [];

        try {
            DB::transaction(function () use ($ids, &$terhapus) {
                // Urutan child -> parent -- lihat dokblok kelas ini.
                $terhapus['PembayaranDetail'] = PembayaranDetail::whereIn('id', $ids['PembayaranDetail'])->delete();
                $terhapus['Pembayaran'] = Pembayaran::whereIn('id', $ids['Pembayaran'])->delete();
                $terhapus['InvoiceBrandDetail'] = InvoiceBrandDetail::whereIn('id', $ids['InvoiceBrandDetail'])->delete();
                $terhapus['TagihanBrandInvoice (pivot batch<->invoice)'] = TagihanBrandInvoice::whereIn('id', $ids['TagihanBrandInvoice (pivot batch<->invoice)'])->delete();
                $terhapus['InvoiceBrand'] = InvoiceBrand::whereIn('id', $ids['InvoiceBrand'])->delete();
                $terhapus['TagihanBrandRecord (tagihan_batch + tagihan_brand lama)'] = TagihanBrandRecord::whereIn('id', $ids['TagihanBrandRecord (tagihan_batch + tagihan_brand lama)'])->delete();
                $terhapus['PengirimanDetail'] = PengirimanDetail::whereIn('id', $ids['PengirimanDetail'])->delete();
                $terhapus['Pengiriman'] = Pengiriman::whereIn('id', $ids['Pengiriman'])->delete();
            });
        } catch (Throwable $e) {
            $this->error('GAGAL DI TENGAH JALAN -- SELURUH perubahan sudah di-rollback, TIDAK ADA data yang berubah.');
            $this->error('Pesan error: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Berhasil dihapus (transaksi ter-commit permanen):');
        $this->table(['Jenis Data', 'Jumlah Terhapus'], collect($terhapus)->map(fn ($jumlah, $label) => [$label, $jumlah])->values()->all());

        $this->newLine();
        $this->comment(
            'Brand "' . $brand->nama_brand . '" dan seluruh Artikel/ArtikelVariant miliknya TIDAK disentuh sama sekali.'
        );
        $this->comment('Saran verifikasi manual lewat `php artisan tinker`:');
        $this->line('  $brand = \App\Models\Brand::where("nama_brand", "' . $brand->nama_brand . '")->first();');
        $this->line('  \App\Models\ArtikelVariant::whereHas("artikel", fn ($q) => $q->where("brand_id", $brand->id))->count(); // varian tetap utuh');
        $this->line('  \App\Models\ArtikelVariant::whereHas("artikel", fn ($q) => $q->where("brand_id", $brand->id))->get()->pluck("sisa_stok", "id"); // seharusnya 0 semua (kalau tidak ada Produksi/Penyesuaian Stok tersisa)');

        return self::SUCCESS;
    }
}
