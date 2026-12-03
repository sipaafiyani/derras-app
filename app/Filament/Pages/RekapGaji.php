<?php

namespace App\Filament\Pages;

use App\Models\PeriodeGaji;
use App\Models\ProduksiHarian;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class RekapGaji extends Page
{
    protected string $view = 'filament.pages.rekap-gaji';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Rekap Gaji Pegawai';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?string $title = 'Rekap Gaji Pegawai';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    /**
     * ID pegawai yang barisnya sedang di-expand di tabel ringkasan (null = tidak ada yang
     * expand). Cuma SATU baris yang bisa expand sekaligus -- klik nama pegawai yang sama
     * lagi = collapse (lihat toggleExpand()).
     */
    public ?int $expandedPegawaiId = null;

    public function mount(): void
    {
        $this->form->fill([
            'tanggal_mulai' => now()->startOfWeek()->toDateString(),
            'tanggal_selesai' => now()->endOfWeek()->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('tanggal_mulai')
                    ->label('Tanggal Mulai')
                    ->live()
                    ->required(),
                DatePicker::make('tanggal_selesai')
                    ->label('Tanggal Selesai')
                    ->live()
                    ->required(),
            ])
            ->statePath('data')
            ->columns(2);
    }

    public function getTanggalMulai(): string
    {
        return $this->data['tanggal_mulai'] ?? now()->startOfWeek()->toDateString();
    }

    public function getTanggalSelesai(): string
    {
        return $this->data['tanggal_selesai'] ?? now()->endOfWeek()->toDateString();
    }

    /**
     * Rekap gaji per pegawai pada rentang tanggal terpilih, diurutkan dari total gaji terbesar.
     *
     * @return Collection<int, object>
     */
    public function getRekapPegawai(): Collection
    {
        // jumlah_artikel = jumlah ARTIKEL (produk) yang beda, bukan jumlah varian
        // warna/ukuran yang beda -- makanya di-JOIN sampai ke artikel_variants dan di-COUNT
        // DISTINCT dari artikel_id di sana, bukan dari artikel_variant_id di produksi_harians.
        return ProduksiHarian::query()
            ->join('pegawais', 'pegawais.id', '=', 'produksi_harians.pegawai_id')
            ->join('artikel_variants', 'artikel_variants.id', '=', 'produksi_harians.artikel_variant_id')
            ->whereBetween('produksi_harians.tanggal', [$this->getTanggalMulai(), $this->getTanggalSelesai()])
            ->groupBy('produksi_harians.pegawai_id', 'pegawais.nama')
            ->orderByDesc('total_gaji')
            ->select([
                'produksi_harians.pegawai_id',
                'pegawais.nama as nama_pegawai',
                DB::raw('COUNT(DISTINCT artikel_variants.artikel_id) as jumlah_artikel'),
                DB::raw('SUM(produksi_harians.subtotal) as total_gaji'),
            ])
            ->get();
    }

    /**
     * Dihitung terpisah dari getRekapPegawai() dengan query non-grouped supaya benar-benar
     * menjumlahkan seluruh baris (SUM di atas query yang sudah di-GROUP BY hanya akan
     * mengembalikan total dari grup pertama, bukan grand total).
     */
    public function getTotalGajiKeseluruhan(): float
    {
        return (float) ProduksiHarian::query()
            ->whereBetween('tanggal', [$this->getTanggalMulai(), $this->getTanggalSelesai()])
            ->sum('subtotal');
    }

    public function toggleExpand(int $pegawaiId): void
    {
        $this->expandedPegawaiId = $this->expandedPegawaiId === $pegawaiId ? null : $pegawaiId;
    }

    /**
     * Rincian produksi harian milik SATU pegawai dalam rentang tanggal filter utama yang
     * sama dengan getRekapPegawai() -- SENGAJA baru dipanggil dari Blade cuma untuk baris
     * yang sedang di-expand ($expandedPegawaiId), bukan di-load untuk semua pegawai
     * sekaligus di awal render (lihat rekap-gaji.blade.php, dibungkus @if).
     *
     * Dikelompokkan PER TANGGAL (bukan per baris) -- 1 pegawai bisa punya lebih dari 1
     * baris produksi_harian di tanggal yang sama (mis. kerjain 2 artikel beda hari yang
     * sama), groupBy() di level Collection PHP memastikan SEMUA baris ikut, tidak ada yang
     * tertimpa/hilang (beda dengan groupBy() di query SQL yang akan menggabungkan/meng-agregasi
     * baris-baris itu jadi satu).
     *
     * subtotal per baris REUSE langsung kolom produksi_harians.subtotal (snapshot
     * upah_per_pcs_saat_itu x jumlah_pcs SAAT itu diproduksi) -- kolom yang SAMA PERSIS
     * dijumlah lewat SUM() di getRekapPegawai()/getTotalGajiKeseluruhan(), BUKAN dihitung
     * ulang manual dari harga upah_jahit_per_pcs Artikel SEKARANG (yang bisa saja sudah
     * berubah sejak tanggal produksi itu) -- supaya SUM seluruh subtotal grup tanggal di
     * sini dijamin sama persis dengan Total Gaji di baris ringkasan, bukan cuma kebetulan
     * mirip.
     *
     * @return Collection<string, Collection<int, ProduksiHarian>> Keyed per tanggal
     *         (format Y-m-d), urut tanggal TERLAMA ke TERBARU.
     */
    public function getRincianHarian(int $pegawaiId): Collection
    {
        return ProduksiHarian::query()
            ->where('pegawai_id', $pegawaiId)
            ->whereBetween('tanggal', [$this->getTanggalMulai(), $this->getTanggalSelesai()])
            ->with(['artikelVariant.artikel', 'artikelVariant.warna', 'artikelVariant.ukuran'])
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (ProduksiHarian $produksiHarian): string => \Illuminate\Support\Carbon::parse($produksiHarian->tanggal)->toDateString());
    }

    public function getPeriodeGaji(): ?PeriodeGaji
    {
        return PeriodeGaji::query()
            ->where('tanggal_mulai', $this->getTanggalMulai())
            ->where('tanggal_selesai', $this->getTanggalSelesai())
            ->first();
    }

    public function isPeriodeFinal(): bool
    {
        return $this->getPeriodeGaji()?->status === 'final';
    }

    public function finalisasiPeriode(): void
    {
        $periode = PeriodeGaji::firstOrNew([
            'tanggal_mulai' => $this->getTanggalMulai(),
            'tanggal_selesai' => $this->getTanggalSelesai(),
        ]);

        if ($periode->exists && $periode->status === 'final') {
            Notification::make()
                ->title('Periode ini sudah difinalisasi sebelumnya.')
                ->warning()
                ->send();

            return;
        }

        $periode->status = 'final';
        $periode->save();

        Notification::make()
            ->title('Periode gaji berhasil difinalisasi.')
            ->success()
            ->send();
    }
}
