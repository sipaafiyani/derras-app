<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Kartu Kasbon PER PEGAWAI -- lihat dokblok lengkap di migration
 * create_kasbon_transaksis_table untuk kenapa nominal selalu positif + arah ditentukan
 * `jenis`, dan kenapa catatan_gajian_harian_id menandai baris yang dihasilkan otomatis.
 *
 * Polanya SENGAJA dibuat semirip mungkin dengan HutangBahanBakuTransaksi (lihat dokblok
 * lengkap di sana) -- beda utamanya cuma saldo di sini di-scope PER PEGAWAI (partition by
 * pegawai_id), bukan satu akun global.
 */
class KasbonTransaksi extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'kasbon_transaksis';

    protected $fillable = [
        'pegawai_id',
        'tanggal',
        'jenis',
        'nominal',
        'keterangan',
        'catatan_gajian_harian_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (KasbonTransaksi $transaksi) {
            $transaksi->created_by ??= auth()->id();

            static::validasiSebelumSimpan($transaksi);
        });

        static::updating(function (KasbonTransaksi $transaksi) {
            if ($transaksi->getOriginal('catatan_gajian_harian_id') !== null) {
                throw new RuntimeException(
                    'Baris potongan kasbon ini dihasilkan otomatis dari finalisasi gajian mingguan dan tidak bisa diubah manual.'
                );
            }

            static::validasiSebelumSimpan($transaksi);
        });

        static::deleting(function (KasbonTransaksi $transaksi) {
            // getOriginal() -- BUKAN accessor dihasilkanOtomatis (yang membaca atribut
            // in-memory). Lihat dokblok identik di AbsensiHarian::booted() soal kenapa:
            // fill()/update() bisa mencemari atribut in-memory SEBELUM guard 'updating' di
            // atas menolaknya, jadi delete() yang menyusul setelah percobaan update() yang
            // gagal harus tetap merujuk nilai DB asli, bukan atribut yang sudah tercemar.
            if ($transaksi->getOriginal('catatan_gajian_harian_id') !== null) {
                throw new RuntimeException(
                    'Baris potongan kasbon ini dihasilkan otomatis dari finalisasi gajian mingguan dan tidak bisa dihapus manual.'
                );
            }
        });
    }

    /**
     * Backup validasi di level model -- pola yang sama dengan
     * HutangBahanBakuTransaksi::validasiSebelumSimpan().
     */
    private static function validasiSebelumSimpan(KasbonTransaksi $transaksi): void
    {
        if ((float) $transaksi->nominal <= 0) {
            throw new RuntimeException('Nominal harus lebih dari 0 -- arah tambah/kurang kasbon sudah ditentukan oleh Jenis, bukan oleh tanda pada nominal.');
        }

        if (! in_array($transaksi->jenis, ['pinjam', 'potong'], true)) {
            throw new RuntimeException("Jenis transaksi tidak valid: \"{$transaksi->jenis}\". Harus 'pinjam' atau 'potong'.");
        }
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class);
    }

    public function catatanGajianHarian(): BelongsTo
    {
        return $this->belongsTo(CatatanGajianHarian::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Baris 'potong' yang digenerate otomatis oleh CatatanGajianHarian::finalisasiMinggu()
     * -- read-only lewat Resource (lihat guard di booted() di atas + KasbonTransaksiResource).
     */
    public function getDihasilkanOtomatisAttribute(): bool
    {
        return $this->catatan_gajian_harian_id !== null;
    }

    /**
     * Scope: saldo berjalan PER PEGAWAI lewat window function, partition by pegawai_id --
     * sama persis prinsipnya dengan HutangBahanBakuTransaksi::scopeDenganSaldoBerjalan()
     * (lihat dokblok lengkap di sana), bedanya di sini PARTITION BY pegawai_id supaya saldo
     * berjalan pegawai A tidak tercampur akumulasi pegawai B walau tabelnya menampilkan
     * semua pegawai sekaligus.
     */
    public function scopeDenganSaldoBerjalan(Builder $query): Builder
    {
        return $query
            ->selectRaw(
                'kasbon_transaksis.*, '
                . "SUM(CASE WHEN kasbon_transaksis.jenis = 'pinjam' "
                . 'THEN kasbon_transaksis.nominal '
                . 'ELSE -kasbon_transaksis.nominal END) '
                . 'OVER (PARTITION BY kasbon_transaksis.pegawai_id ORDER BY kasbon_transaksis.tanggal, kasbon_transaksis.id) '
                . 'as saldo_berjalan'
            )
            ->orderBy('pegawai_id')
            ->orderBy('tanggal')
            ->orderBy('id');
    }

    /**
     * Saldo kasbon SAAT INI untuk 1 pegawai -- SUM pinjam dikurangi SUM potong, dipakai
     * live oleh CatatanGajianHarian::hitungUntuk() untuk menentukan potongan minggu ini,
     * dan oleh halaman Absensi Harian untuk menampilkan info saldo.
     */
    public static function saldoPegawai(int $pegawaiId): float
    {
        $totalPinjam = (float) static::query()->where('pegawai_id', $pegawaiId)->where('jenis', 'pinjam')->sum('nominal');
        $totalPotong = (float) static::query()->where('pegawai_id', $pegawaiId)->where('jenis', 'potong')->sum('nominal');

        return $totalPinjam - $totalPotong;
    }
}
