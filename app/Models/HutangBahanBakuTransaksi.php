<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Kartu Hutang Bahan Baku -- satu akun hutang GLOBAL (bukan per vendor, TIDAK ADA kolom
 * vendor_id sama sekali) untuk pembelian bahan baku (kain), menggantikan pencatatan manual
 * di Excel. BERDIRI SENDIRI, TIDAK terhubung ke modul Bahan Baku (stok)/Vendor/modul lain
 * manapun lewat foreign key atau query apa pun -- murni pencatatan hutang.
 *
 * Dua jenis transaksi (kolom 'jenis', string biasa -- lihat catatan di migration kenapa
 * bukan DB enum):
 * - 'barang_masuk': kain diterima dari vendor -> MENAMBAH hutang.
 * - 'pembayaran': tagihan yang dibayar ke vendor (di data Excel lama disebut
 *   "Potongan Kain") -> MENGURANGI hutang.
 *
 * nominal SELALU disimpan positif -- arah tambah/kurang ditentukan kolom 'jenis', BUKAN
 * tanda +/- pada nominal itu sendiri.
 *
 * "Sisa Hutang" TIDAK PERNAH disimpan sebagai kolom statis -- SELALU dihitung: baik sebagai
 * saldo berjalan per baris (scopeDenganSaldoBerjalan(), lihat dokblok lengkap di sana) atau
 * sebagai angka ringkasan tunggal (totalSisaHutangSaatIni()) -- konsisten dengan prinsip
 * "single source of truth, tidak ada 2 sumber kebenaran yang bisa tidak sinkron" yang sudah
 * dipegang project ini untuk sisa_stok/status_pembayaran di modul lain.
 */
class HutangBahanBakuTransaksi extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'hutang_bahan_baku_transaksi';

    protected $fillable = [
        'tanggal',
        'jenis',
        'keterangan',
        'nominal',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (HutangBahanBakuTransaksi $transaksi) {
            $transaksi->created_by ??= auth()->id();

            static::validasiSebelumSimpan($transaksi);
        });

        static::updating(function (HutangBahanBakuTransaksi $transaksi) {
            static::validasiSebelumSimpan($transaksi);
        });
    }

    /**
     * Backup validasi di level model -- lihat closure ->rule() custom (BUKAN ->minValue(),
     * lihat dokblok lengkap di sana kenapa) di HutangBahanBakuForm untuk pesan error yang
     * ramah SEBELUM submit; guard ini tetap berlaku meskipun data masuk lewat jalur lain
     * yang tidak lewat form Filament sama sekali (mis. seeder/tinker/API di masa depan) --
     * pola sama persis dengan InvoiceBrandDetail::alasanTidakBisaDisimpan() dkk di seluruh
     * project ini.
     */
    private static function validasiSebelumSimpan(HutangBahanBakuTransaksi $transaksi): void
    {
        if ((float) $transaksi->nominal <= 0) {
            throw new RuntimeException('Nominal harus lebih dari 0 -- arah tambah/kurang hutang sudah ditentukan oleh Jenis, bukan oleh tanda pada nominal.');
        }

        if (! in_array($transaksi->jenis, ['barang_masuk', 'pembayaran'], true)) {
            throw new RuntimeException("Jenis transaksi tidak valid: \"{$transaksi->jenis}\". Harus 'barang_masuk' atau 'pembayaran'.");
        }
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scope: tambahkan kolom virtual 'saldo_berjalan' (running balance sampai & termasuk
     * baris ini) lewat SQL WINDOW FUNCTION -- PENDEKATAN (a) dari 2 opsi yang diminta,
     * dipilih (bukan opsi b/hitung di PHP) karena:
     * 1. MySQL server project ini SUDAH dikonfirmasi 8.0.33 (>= 8.0.2, window function
     *    didukung penuh) -- tidak ada risiko kompatibilitas.
     * 2. Dihitung di level QUERY (bukan di-loop PHP setelah fetch) berarti otomatis BENAR
     *    di tengah paginasi Filament Table -- window function menghitung SUM(...) OVER(...)
     *    atas SELURUH baris yang lolos WHERE, TIDAK dibatasi oleh LIMIT/OFFSET pagination
     *    (LIMIT cuma memotong baris OUTPUT akhir, tidak membatasi frame window) -- jadi
     *    saldo_berjalan di halaman ke-3 tetap akurat dari akumulasi SEMUA baris sebelumnya,
     *    persis requirement poin 4. Pendekatan (b) butuh fetch SEMUA baris dulu ke PHP
     *    (mengalahkan tujuan paginasi) atau butuh query terpisah utk starting-balance tiap
     *    halaman -- lebih rumit tanpa manfaat, dihindari.
     *
     * ->orderBy('tanggal')->orderBy('id') EKSPLISIT di query LUAR (bukan cuma di dalam
     * OVER()) -- secara SQL STANDARD, window function TIDAK menjamin urutan ROW OUTPUT
     * akhir, cuma menjamin urutan AKUMULASI di dalam framenya sendiri; SELECT tanpa ORDER
     * BY luar berarti urutan baris yang dikembalikan tidak terdefinisi (implementation-
     * defined). SUDAH DICOBA lewat break/fix test: menghapus baris ORDER BY luar ini TIDAK
     * membuat hasil jadi salah di MySQL 8.0.33 (optimizer-nya kebetulan tetap mengembalikan
     * baris terurut sesuai ORDER BY di dalam OVER(), bahkan dengan data yang SENGAJA
     * di-insert tidak berurutan tanggal) -- tapi itu perilaku IMPLEMENTATION-DEFINED yang
     * TIDAK dijamin oleh standar SQL manapun (versi MySQL lain, query planner yang beda,
     * atau index yang ditambahkan di masa depan bisa saja mengembalikan urutan berbeda).
     * ORDER BY eksplisit ini dipertahankan sebagai KEPASTIAN, bukan cuma kebetulan yang
     * terbukti bekerja di setup saat ini.
     *
     * id dipakai sebagai tie-breaker SETELAH tanggal (bukan cuma ORDER BY tanggal saja) --
     * kalau ada lebih dari satu transaksi di tanggal yang sama, urutannya jadi mengikuti
     * urutan input (id bertambah), bukan urutan tak terdefinisi dari MySQL.
     */
    public function scopeDenganSaldoBerjalan(Builder $query): Builder
    {
        return $query
            ->selectRaw(
                "hutang_bahan_baku_transaksi.*, "
                . "SUM(CASE WHEN hutang_bahan_baku_transaksi.jenis = 'barang_masuk' "
                . "THEN hutang_bahan_baku_transaksi.nominal "
                . "ELSE -hutang_bahan_baku_transaksi.nominal END) "
                . "OVER (ORDER BY hutang_bahan_baku_transaksi.tanggal, hutang_bahan_baku_transaksi.id) "
                . 'as saldo_berjalan'
            )
            ->orderBy('tanggal')
            ->orderBy('id');
    }

    /**
     * Angka ringkasan "hutang saat ini" -- SUM seluruh barang_masuk dikurangi SUM seluruh
     * pembayaran, dari SELURUH data (bukan per periode/halaman). SECARA MATEMATIS ini akan
     * selalu identik dengan saldo_berjalan baris TERAKHIR (kronologis) dari
     * scopeDenganSaldoBerjalan() -- disediakan sebagai method TERPISAH (dua query SUM
     * sederhana, bukan menyaring hasil scope di atas) supaya bisa dipanggil ringan tanpa
     * perlu fetch/urutkan seluruh baris transaksi dulu, cocok dipakai sebagai widget
     * ringkasan yang tampil sendiri di atas tabel.
     */
    public static function totalSisaHutangSaatIni(): float
    {
        $totalBarangMasuk = (float) static::query()->where('jenis', 'barang_masuk')->sum('nominal');
        $totalPembayaran = (float) static::query()->where('jenis', 'pembayaran')->sum('nominal');

        return $totalBarangMasuk - $totalPembayaran;
    }
}
