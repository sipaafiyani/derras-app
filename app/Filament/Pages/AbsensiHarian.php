<?php

namespace App\Filament\Pages;

use App\Models\CatatanGajianHarian;
use App\Models\Pegawai;
use App\Models\AbsensiHarian as AbsensiHarianModel;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use UnitEnum;

/**
 * "Absensi Harian" -- grid MIN-SAB per pegawai harian untuk 1 minggu kalender (Minggu s.d.
 * Sabtu), dengan kolom Hari/Perkiraan Gaji yang ter-update live saat checkbox dicentang,
 * dan aksi "Finalisasi" yang membekukan minggu itu jadi snapshot permanen (lihat dokblok
 * lengkap App\Models\CatatanGajianHarian::finalisasiMinggu()).
 *
 * Pola plain-Page + method Livewire dipanggil lewat wire:click dari Blade (BUKAN
 * Filament\Tables\Table/InteractsWithTable) -- grid pegawai x 7-hari-checkbox tidak
 * natural diekspresikan sebagai kolom Table biasa (kolom Table terikat ke 1 atribut model,
 * bukan matriks hari), jadi mengikuti precedent RekapGaji (lihat dokblok lengkap di
 * rekap-gaji.blade.php: tombol wire:click="toggleExpand(...)" biasa, tanpa komponen Form/
 * Table Filament di baris-baris dinamisnya) -- satu-satunya komponen Filament Schema
 * sungguhan di halaman ini adalah DatePicker "lompat ke tanggal" di bawah, yang memang
 * cocok dipakai sebagai field form biasa (->live() bukan ->reactive(), sesuai konvensi
 * project).
 */
class AbsensiHarian extends Page
{
    protected string $view = 'filament.pages.absensi-harian';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Absensi Harian';

    protected static string|UnitEnum|null $navigationGroup = 'Pegawai Harian';

    protected static ?string $title = 'Absensi Harian';

    public string $tanggalFokus;

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->tanggalFokus = now()->toDateString();
        $this->form->fill(['tanggal_lompat' => null]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('tanggal_lompat')
                    ->label('Lompat ke tanggal')
                    ->live()
                    ->afterStateUpdated(function (?string $state): void {
                        if (filled($state)) {
                            $this->tanggalFokus = Carbon::parse($state)->toDateString();
                        }
                    }),
            ])
            ->statePath('data');
    }

    public function getMingguMulai(): Carbon
    {
        return Carbon::parse($this->tanggalFokus)->startOfWeek(Carbon::SUNDAY);
    }

    public function getMingguSelesai(): Carbon
    {
        return $this->getMingguMulai()->copy()->addDays(6);
    }

    /**
     * @return array<int, Carbon>
     */
    public function getHariDalamMinggu(): array
    {
        $mulai = $this->getMingguMulai();

        return array_map(fn (int $i): Carbon => $mulai->copy()->addDays($i), range(0, 6));
    }

    public function mingguSebelumnya(): void
    {
        $this->tanggalFokus = Carbon::parse($this->tanggalFokus)->subWeek()->toDateString();
    }

    public function mingguBerikutnya(): void
    {
        $this->tanggalFokus = Carbon::parse($this->tanggalFokus)->addWeek()->toDateString();
    }

    public function mingguIni(): void
    {
        $this->tanggalFokus = now()->toDateString();
    }

    /**
     * Hanya pegawai tipe='harian' DAN status='aktif' yang masuk grid ini -- pegawai
     * borongan tidak relevan sama sekali (lihat dokblok PengaturanGaji), pegawai nonaktif
     * disembunyikan dari input baru meski riwayat lamanya tetap ada di tabel
     * absensi_harians/catatan_gajian_harians (tidak terhapus, cuma tidak ditawarkan lagi).
     *
     * Diurutkan berdasar kode_pegawai (BUKAN nama) -- lebih natural dibaca petugas absen
     * yang hafal kode urut (H-1, H-2, dst), bukan alfabet nama. SORT_NATURAL dipakai (BUKAN
     * ->orderBy('kode_pegawai') SQL polos) supaya "H-2" tetap di atas "H-10" kalau suatu
     * saat kodenya sampai dobel digit -- sort string SQL biasa akan menaruh "H-10" sebelum
     * "H-2" (karakter '1' < '2'). Pegawai yang BELUM punya kode_pegawai (nullable, lihat
     * memory kode-pegawai.md) didorong ke PALING BAWAH (fallback '~', karakter tinggi di
     * ASCII) -- bukan ke atas, supaya tidak mengacaukan urutan kode yang sudah rapi.
     */
    public function getPegawaiHarianAktif(): Collection
    {
        return Pegawai::query()
            ->where('tipe', 'harian')
            ->where('status', 'aktif')
            ->orderBy('nama')
            ->get()
            ->sortBy(fn (Pegawai $pegawai): string => $pegawai->kode_pegawai ?? '~', SORT_NATURAL)
            ->values();
    }

    /**
     * Baris absensi pegawai ini untuk minggu yang sedang dilihat, di-index per tanggal
     * (Y-m-d) supaya lookup isHadir() di Blade O(1) tanpa query ulang per sel.
     *
     * @return array<string, AbsensiHarianModel>
     */
    protected function getAbsensiMingguUntuk(int $pegawaiId): array
    {
        // whereDate() -- BUKAN whereBetween() dengan string tanggal polos. Lihat dokblok
        // lengkap di CatatanGajianHarian::finalisasiMinggu() untuk alasan: cast 'date'
        // Eloquent bisa tersimpan sebagai "Y-m-d H:i:s" di sisi penyimpanan (tergantung
        // driver DB), whereDate() membungkus kolom dengan DATE() di SQL supaya
        // perbandingan selalu berdasar tanggal murni, bukan string literal.
        return AbsensiHarianModel::query()
            ->where('pegawai_id', $pegawaiId)
            ->whereDate('tanggal', '>=', $this->getMingguMulai()->toDateString())
            ->whereDate('tanggal', '<=', $this->getMingguSelesai()->toDateString())
            ->get()
            ->keyBy(fn (AbsensiHarianModel $absensi): string => $absensi->tanggal->toDateString())
            ->all();
    }

    public function isHadir(int $pegawaiId, string $tanggal): bool
    {
        return array_key_exists($tanggal, $this->getAbsensiMingguUntuk($pegawaiId));
    }

    /**
     * Minggu ini sudah final untuk pegawai tersebut? -- dicek dari catatan_gajian_harians,
     * BUKAN dari ada/tidaknya catatan_gajian_harian_id di baris absensi (keduanya
     * seharusnya selalu konsisten, tapi query ke tabel snapshot lebih langsung menjawab
     * pertanyaan "sudah final?" dan sekaligus dipakai lagi oleh getRingkasan() di bawah
     * untuk membaca snapshot-nya).
     */
    public function getCatatanFinal(int $pegawaiId): ?CatatanGajianHarian
    {
        // whereDate() -- lihat catatan yang sama di getAbsensiMingguUntuk()/
        // CatatanGajianHarian::finalisasiMinggu().
        return CatatanGajianHarian::query()
            ->where('pegawai_id', $pegawaiId)
            ->whereDate('tanggal_mulai', $this->getMingguMulai()->toDateString())
            ->where('status', 'final')
            ->first();
    }

    public function isMingguFinal(int $pegawaiId): bool
    {
        return $this->getCatatanFinal($pegawaiId) !== null;
    }

    /**
     * Ringkasan (hari_hadir, gaji_kotor, potongan_kasbon, gaji_bersih, dst) untuk 1
     * pegawai di minggu yang sedang dilihat -- kalau sudah final, baca dari SNAPSHOT
     * (catatan_gajian_harians, immutable); kalau belum, hitung LIVE lewat
     * CatatanGajianHarian::hitungUntuk() (satu-satunya rumus, dipakai bareng). Kolom Hari
     * dan Perkiraan Gaji di Blade otomatis ter-update tiap render ulang setelah
     * toggleHadir() dipanggil -- tidak perlu state terpisah yang disinkronkan manual.
     *
     * @return array{hari_hadir: int, gaji_mingguan: float, gaji_kotor: float, saldo_kasbon: float, potongan_kasbon: float, sisa_kasbon: float, gaji_bersih: float}
     */
    public function getRingkasan(Pegawai $pegawai): array
    {
        $final = $this->getCatatanFinal($pegawai->id);

        if ($final) {
            return [
                'hari_hadir' => $final->hari_hadir,
                'gaji_mingguan' => (float) $final->gaji_mingguan,
                'gaji_kotor' => (float) $final->gaji_kotor,
                'saldo_kasbon' => (float) $final->sisa_kasbon + (float) $final->potongan_kasbon,
                'potongan_kasbon' => (float) $final->potongan_kasbon,
                'sisa_kasbon' => (float) $final->sisa_kasbon,
                'gaji_bersih' => (float) $final->gaji_bersih,
            ];
        }

        return CatatanGajianHarian::hitungUntuk($pegawai, $this->getMingguMulai(), $this->getMingguSelesai());
    }

    /**
     * Toggle 1 sel (pegawai x tanggal) -- ada baris = hapus, tidak ada = buat. Pegawai
     * SELALU di-fetch ulang dari DB lewat find() (bukan dari getPegawaiHarianAktif() yang
     * sudah di-load) -- pola yang sama dengan Model::find($id) di TargetProduksi/
     * ProduksiHarian booted(), menghindari state basi dalam 1 request Livewire yang sama.
     */
    public function toggleHadir(int $pegawaiId, string $tanggal): void
    {
        if ($this->isMingguFinal($pegawaiId)) {
            Notification::make()
                ->title('Minggu ini sudah final')
                ->body('Absensi minggu yang sudah difinalisasi tidak bisa diubah lagi.')
                ->warning()
                ->send();

            return;
        }

        DB::transaction(function () use ($pegawaiId, $tanggal): void {
            // whereDate() -- lihat catatan yang sama di getAbsensiMingguUntuk().
            $existing = AbsensiHarianModel::query()
                ->where('pegawai_id', $pegawaiId)
                ->whereDate('tanggal', $tanggal)
                ->first();

            if ($existing) {
                $existing->delete();

                return;
            }

            AbsensiHarianModel::create([
                'pegawai_id' => $pegawaiId,
                'tanggal' => $tanggal,
            ]);
        });
    }

    public function finalisasi(int $pegawaiId): void
    {
        $pegawai = Pegawai::find($pegawaiId);

        if (! $pegawai) {
            return;
        }

        try {
            CatatanGajianHarian::finalisasiMinggu($pegawai, $this->getMingguMulai(), $this->getMingguSelesai());

            Notification::make()
                ->title('Gajian minggu ini difinalisasi')
                ->body("Gajian {$pegawai->nama} untuk minggu ini sudah dibekukan dan tidak bisa diubah lagi.")
                ->success()
                ->send();
        } catch (RuntimeException $e) {
            Notification::make()
                ->title('Gagal memfinalisasi')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }
}
