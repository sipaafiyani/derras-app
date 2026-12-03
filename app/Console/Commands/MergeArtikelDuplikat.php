<?php

namespace App\Console\Commands;

use App\Models\Artikel;
use App\Models\ArtikelBahan;
use App\Models\ArtikelVariant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Gabungkan Artikel duplikat (nama_artikel sama + brand_id sama) jadi SATU Artikel
 * "canonical", pindahkan seluruh ArtikelVariant & ArtikelBahan anggota lain ke bawah
 * canonical itu, lalu hapus anggota yang sudah kosong.
 *
 * Latar belakang: sebelum ArtikelVariant dibangun, tiap kombinasi warna x ukuran dulu
 * dibuat sebagai Artikel TERPISAH (bukan 1 Artikel dengan banyak varian seperti sekarang).
 * Sisa dari pola lama itu bikin banyak Artikel dengan nama sama dalam brand yang sama,
 * masing-masing cuma punya 1 ArtikelVariant.
 *
 * --dry-run (DEFAULT): jalankan seluruh proses di dalam transaction lalu ROLLBACK di
 * akhir -- laporan lengkap tercetak, tapi database TIDAK berubah sama sekali.
 * --commit: proses yang SAMA persis, tapi di-COMMIT permanen di akhir.
 */
#[Signature('app:merge-artikel-duplikat {--commit : Eksekusi & simpan perubahan permanen (default: dry-run, transaksi di-rollback di akhir)}')]
#[Description('Gabungkan Artikel duplikat (nama_artikel+brand_id sama, sisa pola lama sebelum ArtikelVariant) jadi 1 Artikel canonical')]
class MergeArtikelDuplikat extends Command
{
    /** @var list<array{nama_artikel: string, brand_id: int, canonical_id: int, artikel_id_beda: int, upah_canonical: string, upah_artikel_ini: string, harga_canonical: string, harga_artikel_ini: string}> */
    private array $warningHargaBeda = [];

    /** @var list<array{artikel_id: int, nama_artikel: string, canonical_id: int, variant_id: int, warna: string, ukuran: string}> */
    private array $warningKonflikVariant = [];

    /** @var list<array{artikel_id: int, nama_artikel: string, alasan: string}> */
    private array $warningTidakBisaDihapus = [];

    private int $jumlahKelompok = 0;

    private int $jumlahArtikelDihapus = 0;

    public function handle(): int
    {
        $commit = (bool) $this->option('commit');

        $this->line($commit
            ? '<fg=yellow;options=bold>=== MODE COMMIT -- perubahan akan disimpan PERMANEN ke database ===</>'
            : '<fg=cyan;options=bold>=== DRY RUN -- seluruh proses dijalankan lalu DI-ROLLBACK, database TIDAK berubah ===</>');

        // Transaction manual (bukan DB::transaction(closure)) supaya mode dry-run bisa
        // eksplisit rollback SETELAH laporan sempat dicetak dari data yang masih ada di
        // dalam transaksi -- closure form akan rollback otomatis begitu closure selesai
        // tanpa exception, tapi tetap butuh percabangan commit/rollback manual di sini,
        // jadi ditulis manual saja dari awal supaya alurnya eksplisit & mudah diikuti.
        DB::beginTransaction();

        try {
            $this->prosesSemuaKelompok();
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

    private function prosesSemuaKelompok(): void
    {
        // Kelompokkan berdasarkan (brand_id, nama_artikel) yang punya lebih dari 1 baris.
        $kelompokList = DB::table('artikels')
            ->select('brand_id', 'nama_artikel')
            ->groupBy('brand_id', 'nama_artikel')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('brand_id')
            ->orderBy('nama_artikel')
            ->get();

        foreach ($kelompokList as $kelompok) {
            $this->jumlahKelompok++;
            $this->prosesKelompok((int) $kelompok->brand_id, $kelompok->nama_artikel);
        }
    }

    private function prosesKelompok(int $brandId, string $namaArtikel): void
    {
        // Canonical = paling lama dibuat -- created_at paling awal, id terkecil sebagai
        // tie-breaker (auto-increment jadi id kecil = dibuat lebih dulu juga secara
        // alami, tapi tetap diurutkan created_at dulu sesuai spesifikasi persis).
        $anggota = Artikel::query()
            ->where('brand_id', $brandId)
            ->where('nama_artikel', $namaArtikel)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $canonical = $anggota->first();
        $nonCanonicalList = $anggota->slice(1);

        $this->line("Kelompok: \"{$namaArtikel}\" (brand_id={$brandId}) -- canonical id={$canonical->id}, {$nonCanonicalList->count()} artikel non-canonical.");

        // 2b: bandingkan harga SEBELUM proses pindah apapun -- tetap lanjut walau beda,
        // cuma dicatat sebagai warning.
        foreach ($nonCanonicalList as $artikel) {
            $this->catatWarningJikaHargaBeda($artikel, $canonical);
        }

        foreach ($nonCanonicalList as $artikel) {
            $this->prosesNonCanonical($artikel, $canonical);
        }
    }

    private function catatWarningJikaHargaBeda(Artikel $artikel, Artikel $canonical): void
    {
        $bedaUpah = round((float) $artikel->upah_jahit_per_pcs, 2) !== round((float) $canonical->upah_jahit_per_pcs, 2);
        $bedaHarga = round((float) $artikel->harga_jual_per_pcs, 2) !== round((float) $canonical->harga_jual_per_pcs, 2);

        if (! $bedaUpah && ! $bedaHarga) {
            return;
        }

        $this->warningHargaBeda[] = [
            'nama_artikel' => $artikel->nama_artikel,
            'brand_id' => $artikel->brand_id,
            'canonical_id' => $canonical->id,
            'artikel_id_beda' => $artikel->id,
            'upah_canonical' => (string) $canonical->upah_jahit_per_pcs,
            'upah_artikel_ini' => (string) $artikel->upah_jahit_per_pcs,
            'harga_canonical' => (string) $canonical->harga_jual_per_pcs,
            'harga_artikel_ini' => (string) $artikel->harga_jual_per_pcs,
        ];
    }

    private function prosesNonCanonical(Artikel $artikel, Artikel $canonical): void
    {
        $adaVariantKonflik = false;

        // Pindahkan ArtikelVariant satu-satu -- kalau kombinasi warna_id+ukuran_id itu
        // SUDAH ada di bawah canonical (bentrok unique constraint), JANGAN dipindah,
        // catat sebagai warning konflik supaya ditangani manual.
        //
        // warna_id nullable sejak migration alter_artikel_variants_warna_id_nullable --
        // ->where('warna_id', $variant->warna_id) di bawah TETAP null-safe apa adanya
        // (Laravel Query Builder otomatis mengubah where($kolom, null) jadi
        // whereNull($kolom), lihat vendor/laravel/framework/.../Query/Builder.php::where(),
        // "if (is_null($value)) { return $this->whereNull(...); }"), TIDAK perlu diubah.
        foreach (ArtikelVariant::where('artikel_id', $artikel->id)->with(['warna', 'ukuran'])->get() as $variant) {
            $sudahAdaDiCanonical = ArtikelVariant::query()
                ->where('artikel_id', $canonical->id)
                ->where('warna_id', $variant->warna_id)
                ->where('ukuran_id', $variant->ukuran_id)
                ->exists();

            if ($sudahAdaDiCanonical) {
                $adaVariantKonflik = true;

                $this->warningKonflikVariant[] = [
                    'artikel_id' => $artikel->id,
                    'nama_artikel' => $artikel->nama_artikel,
                    'canonical_id' => $canonical->id,
                    'variant_id' => $variant->id,
                    // ->warna bisa null (varian "polos" tanpa warna) -- $variant->warna->nama_warna
                    // sebelumnya crash "Attempt to read property on null" untuk kasus ini.
                    'warna' => $variant->warna?->nama_warna ?? 'Tanpa Warna',
                    'ukuran' => $variant->ukuran->nama_ukuran,
                ];

                continue;
            }

            $variant->artikel_id = $canonical->id;
            $variant->save();
        }

        // Pindahkan ArtikelBahan (resep bahan baku) yang belum ada di canonical -- yang
        // sudah ada di canonical dibiarkan (ikut terhapus bersama $artikel kalau delete
        // di bawah berhasil).
        foreach (ArtikelBahan::where('artikel_id', $artikel->id)->get() as $ab) {
            $sudahAdaDiCanonical = ArtikelBahan::query()
                ->where('artikel_id', $canonical->id)
                ->where('bahan_id', $ab->bahan_id)
                ->exists();

            if (! $sudahAdaDiCanonical) {
                $ab->artikel_id = $canonical->id;
                $ab->save();
            }
        }

        if ($adaVariantKonflik) {
            $this->warningTidakBisaDihapus[] = [
                'artikel_id' => $artikel->id,
                'nama_artikel' => $artikel->nama_artikel,
                'alasan' => 'Masih ada ArtikelVariant yang bentrok dengan canonical (lihat daftar warning konflik varian), tidak dihapus.',
            ];

            return;
        }

        // Reuse Artikel::alasanTidakBisaDihapus() yang sudah ada (bukan cuma cek
        // ArtikelVariant/ArtikelBahan yang ditangani proses ini) -- kalau ternyata masih
        // ada relasi lain yang belum di-cover di sini (mis. harga beli subkontraktor,
        // pemakaian bahan harian), JANGAN dihapus paksa (bakal gagal FK constraint
        // mentah), laporkan saja sebagai warning untuk ditangani manual.
        $alasan = $artikel->refresh()->alasanTidakBisaDihapus();

        if ($alasan !== null) {
            $this->warningTidakBisaDihapus[] = [
                'artikel_id' => $artikel->id,
                'nama_artikel' => $artikel->nama_artikel,
                'alasan' => $alasan,
            ];

            return;
        }

        $artikel->delete();
        $this->jumlahArtikelDihapus++;
    }

    private function cetakRingkasan(): void
    {
        $this->newLine();
        $this->line('<fg=cyan;options=bold>=== RINGKASAN ===</>');
        $this->line("Kelompok duplikat diproses : {$this->jumlahKelompok}");
        $this->line("Artikel berhasil digabung/dihapus : {$this->jumlahArtikelDihapus}");

        $this->newLine();

        if ($this->warningHargaBeda === []) {
            $this->info('Tidak ada warning harga beda (upah_jahit_per_pcs / harga_jual_per_pcs semua anggota kelompok konsisten dengan canonical).');
        } else {
            $this->warn('Warning HARGA BEDA (' . count($this->warningHargaBeda) . ') -- tetap diproses pakai nilai canonical, cek manual:');
            $this->table(
                ['Nama Artikel', 'ID Canonical', 'ID Beda', 'Upah Canonical', 'Upah Artikel Ini', 'Harga Canonical', 'Harga Artikel Ini'],
                array_map(fn (array $w): array => [
                    $w['nama_artikel'],
                    $w['canonical_id'],
                    $w['artikel_id_beda'],
                    $w['upah_canonical'],
                    $w['upah_artikel_ini'],
                    $w['harga_canonical'],
                    $w['harga_artikel_ini'],
                ], $this->warningHargaBeda),
            );
        }

        $this->newLine();

        if ($this->warningKonflikVariant === []) {
            $this->info('Tidak ada warning konflik varian (tidak ada kombinasi warna+ukuran yang bentrok antar anggota kelompok).');
        } else {
            $this->warn('Warning KONFLIK VARIAN (' . count($this->warningKonflikVariant) . ') -- TIDAK dipindah, butuh penanganan manual:');
            $this->table(
                ['Artikel ID', 'Nama Artikel', 'Canonical ID', 'Variant ID', 'Warna', 'Ukuran'],
                array_map(fn (array $w): array => [
                    $w['artikel_id'],
                    $w['nama_artikel'],
                    $w['canonical_id'],
                    $w['variant_id'],
                    $w['warna'],
                    $w['ukuran'],
                ], $this->warningKonflikVariant),
            );
        }

        $this->newLine();

        if ($this->warningTidakBisaDihapus === []) {
            $this->info('Semua artikel non-canonical berhasil dikosongkan & dihapus (tidak ada yang tersisa karena konflik).');
        } else {
            $this->warn('Artikel yang TIDAK BISA DIHAPUS penuh (' . count($this->warningTidakBisaDihapus) . ') -- butuh penanganan manual:');
            $this->table(
                ['Artikel ID', 'Nama Artikel', 'Alasan'],
                array_map(fn (array $w): array => [$w['artikel_id'], $w['nama_artikel'], $w['alasan']], $this->warningTidakBisaDihapus),
            );
        }
    }
}
