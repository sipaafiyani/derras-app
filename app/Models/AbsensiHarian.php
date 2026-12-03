<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Satu baris = 1 pegawai harian HADIR di 1 tanggal -- lihat dokblok lengkap di migration
 * create_absensi_harians_table untuk kenapa kehadiran dicatat lewat ada/tidaknya baris
 * (bukan kolom boolean), dan kenapa catatan_gajian_harian_id dipakai sebagai flag lock.
 */
class AbsensiHarian extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'absensi_harians';

    protected $fillable = [
        'pegawai_id',
        'tanggal',
        'catatan_gajian_harian_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    /**
     * Guard di level model -- begitu catatan_gajian_harian_id terisi (minggu sudah
     * difinalisasi, lihat CatatanGajianHarian::finalisasiMinggu()), baris ini DIBEKUKAN:
     * tidak boleh diubah ATAU dihapus lewat jalur mana pun, termasuk toggle checkbox di
     * halaman Absensi Harian (AbsensiHarian::toggleHadir() di halaman itu sendiri juga
     * sudah mengecek ini dulu sebelum sampai ke model, tapi guard ini tetap jadi
     * pertahanan lapis kedua yang berlaku apa pun jalur masuknya -- pola yang sama dengan
     * KasbonTransaksi/HutangBahanBakuTransaksi/dkk di seluruh project ini).
     */
    protected static function booted(): void
    {
        static::updating(function (AbsensiHarian $absensi) {
            if ($absensi->getOriginal('catatan_gajian_harian_id') !== null) {
                throw new RuntimeException('Absensi minggu ini sudah final dan tidak bisa diubah lagi.');
            }
        });

        static::deleting(function (AbsensiHarian $absensi) {
            // getOriginal() -- BUKAN atribut langsung ($absensi->catatan_gajian_harian_id).
            // fill()/update() menulis ke atribut IN-MEMORY SEBELUM event 'updating' di atas
            // sempat menolaknya lewat exception -- kalau sebelumnya ada percobaan update()
            // yang GAGAL (ditolak guard di atas), atribut in-memory sudah sempat berubah
            // jadi null walau penyimpanan ke DB batal/tidak pernah terjadi (terbukti nyata
            // lewat test yang sengaja dibuat gagal dulu: delete() setelah update() gagal
            // lolos begitu saja karena mengecek atribut yang sudah "tercemar"). getOriginal()
            // tetap mengacu ke nilai DB asli yang terakhir berhasil tersimpan/dimuat,
            // kebal dari pencemaran itu.
            if ($absensi->getOriginal('catatan_gajian_harian_id') !== null) {
                throw new RuntimeException('Absensi minggu ini sudah final dan tidak bisa dihapus lagi.');
            }
        });
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class);
    }

    public function catatanGajianHarian(): BelongsTo
    {
        return $this->belongsTo(CatatanGajianHarian::class);
    }
}
