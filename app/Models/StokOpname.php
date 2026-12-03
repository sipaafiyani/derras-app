<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class StokOpname extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'stok_opnames';

    protected $fillable = [
        'nomor',
        'tanggal',
        'brand_id',
        'status',
        'catatan',
        'user_id',
        'selesai_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'selesai_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (StokOpname $opname) {
            if (blank($opname->status)) {
                $opname->status = 'draft';
            }

            if (blank($opname->nomor)) {
                $opname->nomor = static::nomorBerikutnya($opname->tanggal);
            }

            if ($opname->user_id === null && auth()->check()) {
                $opname->user_id = auth()->id();
            }
        });
    }

    /**
     * Nomor opname berikutnya: OPN/{yymm}/{urut 3 digit}, urut di-reset per bulan.
     * Pola string-sortable seperti Pengiriman::formatNoSuratJalan().
     */
    public static function nomorBerikutnya(mixed $tanggal): string
    {
        $tgl = $tanggal ? Carbon::parse($tanggal) : Carbon::now();
        $prefix = 'OPN/' . $tgl->format('ym') . '/';

        $terakhir = static::query()->where('nomor', 'like', $prefix . '%')->max('nomor');
        $urut = $terakhir ? ((int) Str::afterLast($terakhir, '/')) + 1 : 1;

        return $prefix . str_pad((string) $urut, 3, '0', STR_PAD_LEFT);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(StokOpnameDetail::class);
    }

    public function getSudahSelesaiAttribute(): bool
    {
        return $this->status === 'selesai';
    }

    /**
     * Isi baris detail untuk SEMUA varian (atau varian milik brand terpilih), skip varian
     * yang barisnya sudah ada. stok_sistem diisi dari sisa stok saat ini (akan di-snapshot
     * ulang saat finalisasi). Aman dipanggil berkali-kali.
     *
     * @return int jumlah baris baru yang ditambahkan
     */
    public function generateDetail(): int
    {
        if ($this->sudah_selesai) {
            throw new RuntimeException('Opname yang sudah selesai tidak bisa di-generate ulang.');
        }

        $sudahAda = $this->details()->pluck('artikel_variant_id')->all();

        $query = ArtikelVariant::query()->withSisaStok();

        if ($this->brand_id) {
            $query->whereHas('artikel', fn (Builder $q) => $q->where('brand_id', $this->brand_id));
        }

        $ditambah = 0;

        foreach ($query->get() as $variant) {
            if (in_array($variant->id, $sudahAda, true)) {
                continue;
            }

            $this->details()->create([
                'artikel_variant_id' => $variant->id,
                'stok_sistem' => ArtikelVariant::hitungSisaStokDari($variant),
                'stok_fisik' => null,
            ]);

            $ditambah++;
        }

        return $ditambah;
    }

    /**
     * Finalisasi opname:
     * - snapshot ulang stok_sistem tiap detail (nilai TERKINI saat tombol ditekan)
     * - hitung selisih = stok_fisik - stok_sistem untuk baris yang stok_fisik-nya terisi
     * - tiap selisih != 0 -> buat 1 baris penyesuaian_stoks kategori "Koreksi Opname"
     * - status -> selesai
     *
     * @return array{disesuaikan:int, total_masuk:int, total_keluar:int}
     */
    public function selesaikan(): array
    {
        if ($this->sudah_selesai) {
            throw new RuntimeException('Opname ini sudah diselesaikan.');
        }

        return DB::transaction(function (): array {
            $disesuaikan = 0;
            $totalMasuk = 0;
            $totalKeluar = 0;

            $details = $this->details()
                ->with('artikelVariant')
                ->get();

            foreach ($details as $detail) {
                // Jaring pengaman kalau finalisasi dipanggil ulang (normalnya diblok guard
                // di atas): buang penyesuaian lama dari detail ini dulu.
                $detail->penyesuaianStoks()->delete();

                $sistem = $detail->artikelVariant
                    ? $detail->artikelVariant->sisa_stok
                    : (int) $detail->stok_sistem;

                $detail->stok_sistem = $sistem;

                if ($detail->stok_fisik === null) {
                    $detail->selisih = null;
                    $detail->save();

                    continue;
                }

                $selisih = (int) $detail->stok_fisik - (int) $sistem;
                $detail->selisih = $selisih;
                $detail->save();

                if ($selisih === 0) {
                    continue;
                }

                PenyesuaianStok::create([
                    'artikel_variant_id' => $detail->artikel_variant_id,
                    'stok_opname_detail_id' => $detail->id,
                    'tanggal' => $this->tanggal,
                    'arah' => $selisih > 0 ? 'masuk' : 'keluar',
                    'jumlah_pcs' => abs($selisih),
                    'kategori' => PenyesuaianStok::KATEGORI_OPNAME,
                    'catatan' => 'Hasil stok opname ' . $this->nomor,
                    'user_id' => auth()->id(),
                ]);

                $disesuaikan++;
                $selisih > 0 ? $totalMasuk += $selisih : $totalKeluar += abs($selisih);
            }

            $this->status = 'selesai';
            $this->selesai_at = now();
            $this->save();

            return [
                'disesuaikan' => $disesuaikan,
                'total_masuk' => $totalMasuk,
                'total_keluar' => $totalKeluar,
            ];
        });
    }

    /**
     * Batalkan opname yang sudah selesai: hapus semua penyesuaian yang dihasilkannya,
     * kosongkan selisih, balik ke draft. Stok kembali seperti sebelum finalisasi.
     */
    public function batalkan(): void
    {
        if (! $this->sudah_selesai) {
            throw new RuntimeException('Hanya opname berstatus "selesai" yang bisa dibatalkan.');
        }

        DB::transaction(function (): void {
            PenyesuaianStok::query()
                ->whereIn('stok_opname_detail_id', $this->details()->pluck('id'))
                ->delete();

            $this->details()->update(['selisih' => null]);

            $this->status = 'draft';
            $this->selesai_at = null;
            $this->save();
        });
    }

    /**
     * @return string|null Alasan kenapa opname tidak bisa dihapus, atau null kalau aman.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        if ($this->sudah_selesai) {
            return 'Opname "' . $this->nomor . '" sudah diselesaikan dan sudah membuat penyesuaian stok. '
                . 'Klik "Batalkan Opname" dulu (mengembalikan stok), baru bisa dihapus.';
        }

        return null;
    }
}
