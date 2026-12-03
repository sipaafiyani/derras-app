<?php

namespace App\Filament\Pages;

use App\Models\PeriodePembayaranSubkontraktor;
use App\Models\ProduksiEksternal;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class RekapPembayaranSubkontraktor extends Page
{
    protected string $view = 'filament.pages.rekap-pembayaran-subkontraktor';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Rekap Pembayaran Vendor';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?string $title = 'Rekap Pembayaran Vendor';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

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
     * Rekap pembayaran per subkontraktor pada rentang tanggal terpilih, diurutkan dari
     * total_bayar terbesar.
     *
     * @return Collection<int, object>
     */
    public function getRekapSubkontraktor(): Collection
    {
        // jumlah_artikel = jumlah ARTIKEL (produk) yang beda, bukan jumlah varian
        // warna/ukuran yang beda -- lihat catatan sama di RekapGaji::getRekapPegawai().
        return ProduksiEksternal::query()
            ->join('subkontraktors', 'subkontraktors.id', '=', 'produksi_eksternals.subkontraktor_id')
            ->join('artikel_variants', 'artikel_variants.id', '=', 'produksi_eksternals.artikel_variant_id')
            ->whereBetween('produksi_eksternals.tanggal', [$this->getTanggalMulai(), $this->getTanggalSelesai()])
            ->groupBy('produksi_eksternals.subkontraktor_id', 'subkontraktors.nama_konveksi')
            ->orderByDesc('total_bayar')
            ->select([
                'produksi_eksternals.subkontraktor_id',
                'subkontraktors.nama_konveksi',
                DB::raw('COUNT(DISTINCT artikel_variants.artikel_id) as jumlah_artikel'),
                DB::raw('SUM(produksi_eksternals.subtotal) as total_bayar'),
            ])
            ->get();
    }

    /**
     * Dihitung terpisah dari getRekapSubkontraktor() dengan query non-grouped supaya
     * benar-benar menjumlahkan seluruh baris (SUM di atas query yang sudah di-GROUP BY hanya
     * akan mengembalikan total dari grup pertama, bukan grand total -- lihat catatan yang
     * sama di RekapGaji::getTotalGajiKeseluruhan()/TagihanBrand::getTotalTagihan(), sudah
     * pernah terbukti salah kalau dipaksakan pakai Filament Table Summarizer\Sum).
     */
    public function getTotalBayarKeseluruhan(): float
    {
        return (float) ProduksiEksternal::query()
            ->whereBetween('tanggal', [$this->getTanggalMulai(), $this->getTanggalSelesai()])
            ->sum('subtotal');
    }

    /**
     * Periode ini dianggap sudah difinalisasi kalau minimal ada satu baris
     * PeriodePembayaranSubkontraktor untuk rentang tanggal yang sama persis -- karena
     * finalisasiPeriode() selalu memproses SEMUA subkontraktor dalam agregasi sekaligus
     * dalam satu klik, jadi "ada satu baris" berarti "periode ini sudah pernah difinalisasi".
     */
    public function isPeriodeFinal(): bool
    {
        return PeriodePembayaranSubkontraktor::query()
            ->where('tanggal_mulai', $this->getTanggalMulai())
            ->where('tanggal_selesai', $this->getTanggalSelesai())
            ->exists();
    }

    public function finalisasiPeriode(): void
    {
        if ($this->isPeriodeFinal()) {
            Notification::make()
                ->title('Periode ini sudah difinalisasi sebelumnya.')
                ->warning()
                ->send();

            return;
        }

        $rekap = $this->getRekapSubkontraktor();

        if ($rekap->isEmpty()) {
            Notification::make()
                ->title('Tidak ada data produksi eksternal pada periode ini untuk difinalisasi.')
                ->warning()
                ->send();

            return;
        }

        foreach ($rekap as $row) {
            PeriodePembayaranSubkontraktor::firstOrCreate(
                [
                    'subkontraktor_id' => $row->subkontraktor_id,
                    'tanggal_mulai' => $this->getTanggalMulai(),
                    'tanggal_selesai' => $this->getTanggalSelesai(),
                ],
                [
                    'total_bayar' => $row->total_bayar,
                    'status' => 'final',
                ],
            );
        }

        Notification::make()
            ->title('Periode pembayaran subkontraktor berhasil difinalisasi.')
            ->success()
            ->send();
    }
}
