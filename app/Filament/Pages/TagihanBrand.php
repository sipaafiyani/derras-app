<?php

namespace App\Filament\Pages;

use App\Models\Brand;
use App\Models\TagihanBrandRecord;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Laporan REKAP tagihan brand per PERIODE (rentang tanggal kirim) -- selalu dihitung live
 * dari pengiriman_details, jadi selalu mencerminkan data pengiriman aktual saat ini.
 *
 * SENGAJA terpisah total dari App\Filament\Resources\InvoiceBrands\* (InvoiceBrand +
 * Pembayaran): itu sistem invoicing PER-ITEM dengan tracking pembayaran parsial per baris
 * (qty & harga di-input manual sebagai snapshot, tidak diambil/divalidasi dari
 * pengiriman_details sama sekali). Keduanya TIDAK saling mengacu lewat foreign key atau
 * query apa pun -- pilih pakai yang mana sesuai kebutuhan (rekap periode vs invoicing
 * per-item), tapi jangan asumsikan totalnya akan selalu sama untuk brand yang sama, karena
 * sumber datanya memang berbeda.
 */
class TagihanBrand extends Page
{
    protected string $view = 'filament.pages.tagihan-brand';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $navigationLabel = 'Tagihan Brand';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?string $title = 'Tagihan Brand';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            // Beda dari RekapPembayaranSubkontraktor: brand_id sengaja dibiarkan kosong
            // (tidak ada "brand pertama" yang otomatis relevan) -- user WAJIB pilih brand
            // dulu karena tagihan memang per brand, bukan agregasi semua brand sekaligus.
            'brand_id' => null,
            'tanggal_mulai' => now()->startOfMonth()->toDateString(),
            'tanggal_selesai' => now()->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('brand_id')
                    ->label('Brand')
                    ->options(fn (): array => Brand::query()->orderBy('nama_brand')->pluck('nama_brand', 'id')->all())
                    ->searchable()
                    ->preload()
                    ->live()
                    ->required(),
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
            ->columns(3);
    }

    public function getBrandId(): ?int
    {
        // Native <select> HTML selalu mengirim value sebagai string ke Livewire, dan kalau
        // user klik tombol "X" (clear) di Select, nilainya jadi string kosong '' -- bukan
        // null -- sehingga tidak tertangkap oleh `?? null`. filled() menangani null MAUPUN
        // string kosong, baru di-cast ke int kalau memang ada isinya.
        $brandId = $this->data['brand_id'] ?? null;

        return filled($brandId) ? (int) $brandId : null;
    }

    public function getTanggalMulai(): string
    {
        return $this->data['tanggal_mulai'] ?? now()->startOfMonth()->toDateString();
    }

    public function getTanggalSelesai(): string
    {
        return $this->data['tanggal_selesai'] ?? now()->toDateString();
    }

    /**
     * Rincian tagihan per artikel untuk brand & periode terpilih.
     *
     * @return Collection<int, object>
     */
    public function getRincianTagihan(): Collection
    {
        if (! $this->getBrandId()) {
            return collect();
        }

        // Digroup per VARIAN (artikel+warna+ukuran), bukan cuma per artikel -- stok/pengiriman
        // sekarang dilacak sampai level warna+ukuran, jadi rincian tagihan juga sebaiknya
        // pecah sampai situ (lihat kolom Warna/Ukuran yang sama di pdf.tagihan-brand).
        // Warna & ukuran sekarang master data (tabel warnas/ukurans), bukan string langsung
        // di artikel_variants -- join tambahan diperlukan untuk ambil nama_warna/nama_ukuran.
        //
        // leftJoin ke warnas (BUKAN join biasa) -- warna_id nullable sejak migration
        // alter_artikel_variants_warna_id_nullable (artikel "polos" tanpa varian warna).
        // INNER JOIN akan diam-diam MEMBUANG seluruh baris pengiriman_details yang
        // artikel_variant-nya warna_id null dari rekap ini -- pengiriman artikel polos jadi
        // hilang total dari tagihan tanpa error/peringatan apa pun (bug data hilang secara
        // senyap, bukan cuma tampilan). ukurans tetap join biasa (ukuran_id TIDAK nullable).
        return DB::table('pengiriman_details')
            ->join('artikel_variants', 'artikel_variants.id', '=', 'pengiriman_details.artikel_variant_id')
            ->join('artikels', 'artikels.id', '=', 'artikel_variants.artikel_id')
            ->leftJoin('warnas', 'warnas.id', '=', 'artikel_variants.warna_id')
            ->join('ukurans', 'ukurans.id', '=', 'artikel_variants.ukuran_id')
            ->join('pengirimans', 'pengirimans.id', '=', 'pengiriman_details.pengiriman_id')
            ->where('pengirimans.brand_id', $this->getBrandId())
            ->whereBetween('pengirimans.tanggal_kirim', [$this->getTanggalMulai(), $this->getTanggalSelesai()])
            ->groupBy('artikel_variants.id', 'artikels.nama_artikel', 'warnas.nama_warna', 'ukurans.nama_ukuran')
            ->orderBy('artikels.nama_artikel')
            ->orderBy('warnas.nama_warna')
            ->orderBy('ukurans.nama_ukuran')
            ->select([
                'artikel_variants.id as artikel_variant_id',
                'artikels.nama_artikel',
                'warnas.nama_warna as warna',
                'ukurans.nama_ukuran as ukuran',
                DB::raw('SUM(pengiriman_details.jumlah_dikirim) as total_jumlah_dikirim'),
                DB::raw('SUM(pengiriman_details.subtotal) as total_subtotal'),
            ])
            ->get();
    }

    /**
     * Dihitung terpisah dari getRincianTagihan() dengan query non-grouped supaya benar-benar
     * menjumlahkan seluruh baris (lihat catatan di RekapGaji::getTotalGajiKeseluruhan()).
     */
    public function getTotalTagihan(): float
    {
        if (! $this->getBrandId()) {
            return 0.0;
        }

        return (float) DB::table('pengiriman_details')
            ->join('pengirimans', 'pengirimans.id', '=', 'pengiriman_details.pengiriman_id')
            ->where('pengirimans.brand_id', $this->getBrandId())
            ->whereBetween('pengirimans.tanggal_kirim', [$this->getTanggalMulai(), $this->getTanggalSelesai()])
            ->sum('pengiriman_details.subtotal');
    }

    /**
     * TagihanBrandRecord untuk brand+periode yang sedang difilter, kalau sudah pernah dicetak.
     */
    public function getTagihanRecord(): ?TagihanBrandRecord
    {
        if (! $this->getBrandId()) {
            return null;
        }

        return TagihanBrandRecord::query()
            ->where('brand_id', $this->getBrandId())
            ->where('tanggal_mulai', $this->getTanggalMulai())
            ->where('tanggal_selesai', $this->getTanggalSelesai())
            ->first();
    }

    public function isLunas(): bool
    {
        return $this->getTagihanRecord()?->status === 'lunas';
    }

    /**
     * SELURUH TagihanBrandRecord milik brand terpilih, lintas periode (bukan cuma periode
     * tanggal_mulai/tanggal_selesai yang sedang aktif di filter) -- diurutkan dari
     * tanggal_mulai terbaru ke terlama.
     *
     * @return Collection<int, TagihanBrandRecord>
     */
    public function getRiwayatPembayaran(): Collection
    {
        if (! $this->getBrandId()) {
            return collect();
        }

        return TagihanBrandRecord::query()
            ->where('brand_id', $this->getBrandId())
            ->orderByDesc('tanggal_mulai')
            ->get();
    }

    /**
     * Total seluruh tagihan brand ini sepanjang waktu (semua status, semua periode).
     */
    public function getTotalSeluruhTagihanBrand(): float
    {
        if (! $this->getBrandId()) {
            return 0.0;
        }

        return (float) TagihanBrandRecord::query()
            ->where('brand_id', $this->getBrandId())
            ->sum('total_tagihan');
    }

    /**
     * Total tagihan brand ini yang statusnya masih belum_dibayar, lintas periode.
     */
    public function getTotalBelumDibayarBrand(): float
    {
        if (! $this->getBrandId()) {
            return 0.0;
        }

        return (float) TagihanBrandRecord::query()
            ->where('brand_id', $this->getBrandId())
            ->where('status', 'belum_dibayar')
            ->sum('total_tagihan');
    }

    /**
     * Dipakai oleh DUA tombol "Tandai lunas" di halaman ini: tombol di bagian rincian
     * periode aktif (dipanggil tanpa argumen -- pakai getTagihanRecord(), tagihan untuk
     * brand+periode yang sedang difilter) dan tombol per-baris di tabel Riwayat Pembayaran
     * (dipanggil dengan $tagihanBrandRecordId, bisa menunjuk periode MANAPUN milik brand
     * ini, bukan cuma yang sedang aktif di filter).
     *
     * Tidak perlu logic "refresh" terpisah setelah berhasil -- getTagihanRecord(),
     * getRiwayatPembayaran(), dkk selalu query fresh ke DB setiap dipanggil (tidak
     * di-cache), jadi re-render Livewire biasa (otomatis terjadi setelah method aksi
     * manapun selesai) sudah bikin bagian rincian aktif DAN tabel riwayat sama-sama
     * konsisten dengan data terbaru, tanpa perlu reload halaman manual.
     */
    public function tandaiLunas(?int $tagihanBrandRecordId = null): void
    {
        $tagihan = $tagihanBrandRecordId !== null
            ? TagihanBrandRecord::find($tagihanBrandRecordId)
            : $this->getTagihanRecord();

        if (! $tagihan) {
            Notification::make()
                ->title($tagihanBrandRecordId !== null
                    ? 'Tagihan tidak ditemukan.'
                    : 'Tagihan untuk brand & periode ini belum pernah dicetak.')
                ->warning()
                ->send();

            return;
        }

        if ($tagihan->status === 'lunas') {
            Notification::make()
                ->title('Tagihan ini sudah lunas.')
                ->warning()
                ->send();

            return;
        }

        $tagihan->status = 'lunas';
        $tagihan->tanggal_dibayar = now()->toDateString();
        $tagihan->save();

        $periode = Carbon::parse($tagihan->tanggal_mulai)->locale('id')->translatedFormat('d M Y')
            . ' – ' . Carbon::parse($tagihan->tanggal_selesai)->locale('id')->translatedFormat('d M Y');

        Notification::make()
            ->title("Tagihan periode {$periode} ditandai lunas.")
            ->success()
            ->send();
    }
}
