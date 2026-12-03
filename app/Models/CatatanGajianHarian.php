<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Snapshot HASIL finalisasi gajian mingguan 1 pegawai harian, untuk 1 rentang Minggu-Sabtu
 * -- lihat dokblok lengkap di migration create_catatan_gajian_harians_table untuk kenapa
 * kolom-kolom di sini snapshot (bukan dihitung ulang live), satu-satunya pengecualian dari
 * prinsip "single source of truth selalu dihitung" yang dipegang modul lain di project ini.
 *
 * Dua method STATIS di sini adalah SATU-SATUNYA tempat rumus gajian harian ditulis --
 * dipakai BARENG oleh halaman Absensi Harian (preview live, minggu belum final) dan oleh
 * finalisasi (snapshot permanen) -- supaya angka yang dilihat user SAAT preview selalu
 * identik dengan angka yang benar-benar disimpan saat difinalisasi. Jangan hitung ulang
 * rumus ini di tempat lain mana pun.
 */
class CatatanGajianHarian extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'catatan_gajian_harians';

    protected $fillable = [
        'pegawai_id',
        'tanggal_mulai',
        'tanggal_selesai',
        'gaji_mingguan',
        'hari_hadir',
        'gaji_kotor',
        'potongan_kasbon',
        'sisa_kasbon',
        'gaji_bersih',
        'status',
        'tanggal_bayar',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'tanggal_bayar' => 'date',
        ];
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class);
    }

    public function absensiHarians(): HasMany
    {
        return $this->hasMany(AbsensiHarian::class);
    }

    public function kasbonTransaksis(): HasMany
    {
        return $this->hasMany(KasbonTransaksi::class);
    }

    public function getSudahFinalAttribute(): bool
    {
        return $this->status === 'final';
    }

    /**
     * Rumus gajian satu minggu -- DIPAKAI LIVE (preview belum final) maupun dibekukan jadi
     * snapshot (finalisasiMinggu()). TIDAK menulis apa pun ke DB, murni hitungan dari data
     * yang sudah ada (pegawai->gaji_mingguan, AbsensiHarian::count(), KasbonTransaksi::
     * saldoPegawai()).
     *
     * gaji_kotor = min(gaji_mingguan, round(gaji_mingguan * hari_hadir / 6)) -- dibatasi
     * maksimal gaji_mingguan (hadir 7 hari TIDAK dibayar lebih dari gaji_mingguan penuh,
     * cuma "menyelamatkan" kekurangan hari kalau ada, bukan bonus lembur).
     *
     * potongan_kasbon = min(gaji_kotor, saldo_kasbon_sekarang) -- potongan tidak mungkin
     * melebihi gaji_kotor minggu itu (kasbon besar dipotong bertahap/carry-over ke minggu
     * berikutnya lewat sisa_kasbon, BUKAN membuat gaji_bersih negatif).
     *
     * @return array{hari_hadir: int, gaji_mingguan: float, gaji_kotor: float, saldo_kasbon: float, potongan_kasbon: float, sisa_kasbon: float, gaji_bersih: float}
     */
    public static function hitungUntuk(Pegawai $pegawai, Carbon|string $tanggalMulai, Carbon|string $tanggalSelesai): array
    {
        $mulai = Carbon::parse($tanggalMulai)->startOfDay();
        $selesai = Carbon::parse($tanggalSelesai)->endOfDay();

        $hariHadir = AbsensiHarian::query()
            ->where('pegawai_id', $pegawai->id)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->count();

        $gajiMingguan = (float) ($pegawai->gaji_mingguan ?? 0);
        $gajiKotor = min($gajiMingguan, round($gajiMingguan * $hariHadir / 6));

        $saldoKasbon = KasbonTransaksi::saldoPegawai($pegawai->id);
        $potonganKasbon = min($gajiKotor, max(0.0, $saldoKasbon));
        $sisaKasbon = $saldoKasbon - $potonganKasbon;
        $gajiBersih = $gajiKotor - $potonganKasbon;

        return [
            'hari_hadir' => $hariHadir,
            'gaji_mingguan' => $gajiMingguan,
            'gaji_kotor' => $gajiKotor,
            'saldo_kasbon' => $saldoKasbon,
            'potongan_kasbon' => $potonganKasbon,
            'sisa_kasbon' => $sisaKasbon,
            'gaji_bersih' => $gajiBersih,
        ];
    }

    /**
     * Finalisasi 1 minggu untuk 1 pegawai -- membekukan hasil hitungUntuk() jadi snapshot
     * permanen, mengunci baris absensi minggu itu (catatan_gajian_harian_id terisi), dan
     * mencatat potongan kasbon otomatis (kalau ada) lewat KasbonTransaksi 'potong'.
     *
     * Urutan DI DALAM transaction ini penting: hitungUntuk() dipanggil (membaca saldo
     * kasbon SEBELUM potongan baru ditambahkan) SEBELUM baris KasbonTransaksi 'potong' baru
     * dibuat -- supaya potongan dihitung dari saldo yang benar (tidak sirkular memotong
     * dari saldo yang sudah termasuk potongan itu sendiri).
     *
     * Minggu yang sudah 'final' tidak bisa difinalisasi ulang -- immutable, sesuai
     * requirement eksplisit.
     */
    public static function finalisasiMinggu(Pegawai $pegawai, Carbon|string $tanggalMulai, Carbon|string $tanggalSelesai): self
    {
        return DB::transaction(function () use ($pegawai, $tanggalMulai, $tanggalSelesai): self {
            $mulai = Carbon::parse($tanggalMulai)->startOfDay();
            $selesai = Carbon::parse($tanggalSelesai)->endOfDay();

            // whereDate() -- BUKAN where('tanggal_mulai', $mulai->toDateString()) polos.
            // Cast 'date' Eloquent menyimpan nilai lewat format tanggal GRAMMAR query
            // builder (umumnya 'Y-m-d H:i:s', BUKAN 'Y-m-d' murni) saat di-assign/disimpan
            // -- MySQL (DB produksi/dev project ini) menoleransi ini karena kolomnya
            // bertipe DATE asli (otomatis membuang bagian jam saat INSERT), tapi SQLite
            // (DB testing) menyimpan APA ADANYA sebagai TEXT, menghasilkan baris tersimpan
            // semacam "2026-09-27 00:00:00". where() biasa dengan string tanggal polos
            // ('2026-09-27') GAGAL cocok lewat perbandingan string literal di SQLite
            // (terbukti nyata lewat test yang sengaja dibuat gagal dulu: pencarian baris
            // yang sudah ada tidak ketemu, sampai sempat membuat test re-finalisasi
            // "lolos" cuma karena QueryException unique-constraint yang TIDAK SENGAJA
            // kebetulan juga turunan RuntimeException -- bukan karena guard di bawah ini
            // benar-benar bekerja). whereDate() membungkus kolom dengan fungsi DATE() di
            // SQL, aman konsisten di MySQL maupun SQLite berapa pun format penyimpanan
            // mentahnya.
            $existing = static::query()
                ->where('pegawai_id', $pegawai->id)
                ->whereDate('tanggal_mulai', $mulai->toDateString())
                ->first();

            if ($existing && $existing->sudah_final) {
                throw new RuntimeException("Gajian {$pegawai->nama} untuk minggu ini sudah final dan tidak bisa difinalisasi ulang.");
            }

            $hasil = static::hitungUntuk($pegawai, $mulai, $selesai);

            // updateOrCreate() SENGAJA TIDAK dipakai di sini (berbeda dari
            // HutangBahanBaku/dkk) -- kondisi pencariannya memakai where() mentah secara
            // internal (bukan whereDate()), kena persis masalah yang sama di atas. $existing
            // yang sudah dicari lewat whereDate() di atas dipakai ulang langsung.
            if ($existing) {
                $existing->update([
                    'tanggal_selesai' => $selesai->toDateString(),
                    'gaji_mingguan' => $hasil['gaji_mingguan'],
                    'hari_hadir' => $hasil['hari_hadir'],
                    'gaji_kotor' => $hasil['gaji_kotor'],
                    'potongan_kasbon' => $hasil['potongan_kasbon'],
                    'sisa_kasbon' => $hasil['sisa_kasbon'],
                    'gaji_bersih' => $hasil['gaji_bersih'],
                    'status' => 'final',
                    'tanggal_bayar' => now()->toDateString(),
                ]);

                $catatan = $existing;
            } else {
                $catatan = static::create([
                    'pegawai_id' => $pegawai->id,
                    'tanggal_mulai' => $mulai->toDateString(),
                    'tanggal_selesai' => $selesai->toDateString(),
                    'gaji_mingguan' => $hasil['gaji_mingguan'],
                    'hari_hadir' => $hasil['hari_hadir'],
                    'gaji_kotor' => $hasil['gaji_kotor'],
                    'potongan_kasbon' => $hasil['potongan_kasbon'],
                    'sisa_kasbon' => $hasil['sisa_kasbon'],
                    'gaji_bersih' => $hasil['gaji_bersih'],
                    'status' => 'final',
                    'tanggal_bayar' => now()->toDateString(),
                ]);
            }

            AbsensiHarian::query()
                ->where('pegawai_id', $pegawai->id)
                ->whereDate('tanggal', '>=', $mulai->toDateString())
                ->whereDate('tanggal', '<=', $selesai->toDateString())
                ->update(['catatan_gajian_harian_id' => $catatan->id]);

            if ($hasil['potongan_kasbon'] > 0) {
                KasbonTransaksi::create([
                    'pegawai_id' => $pegawai->id,
                    'tanggal' => $selesai->toDateString(),
                    'jenis' => 'potong',
                    'nominal' => $hasil['potongan_kasbon'],
                    'keterangan' => 'Potongan otomatis gajian final minggu '
                        . $mulai->translatedFormat('d M Y') . ' - ' . $selesai->translatedFormat('d M Y') . '.',
                    'catatan_gajian_harian_id' => $catatan->id,
                ]);
            }

            return $catatan;
        });
    }
}
