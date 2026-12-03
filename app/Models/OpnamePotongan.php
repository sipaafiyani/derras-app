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

/**
 * Modul Cutting & Sablon, Tahap 4 -- stok opname utk layer WIP, pola SAMA PERSIS dengan
 * StokOpname (lihat dokblok method per method di sana utk alasan tiap keputusan -- tidak
 * diulang di sini) TAPI SELALU untuk SATU jenis_stok (hasil_cutting ATAU hasil_sablon),
 * tidak nullable seperti brand_id -- fisiknya memang 2 tumpukan terpisah.
 */
class OpnamePotongan extends Model
{
    protected $table = 'opname_potongans';

    protected $fillable = [
        'nomor',
        'tanggal',
        'jenis_stok',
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
        static::creating(function (OpnamePotongan $opname) {
            if (blank($opname->status)) {
                $opname->status = 'draft';
            }

            if (blank($opname->nomor)) {
                $opname->nomor = static::nomorBerikutnya($opname->jenis_stok, $opname->tanggal);
            }

            if ($opname->user_id === null && auth()->check()) {
                $opname->user_id = auth()->id();
            }
        });
    }

    /**
     * Nomor opname berikutnya: OPC (hasil_cutting) / OPS (hasil_sablon) /{yymm}/{urut 3
     * digit} -- prefix beda per jenis_stok supaya nomor langsung mengindikasikan layer
     * mana tanpa buka detail, urut di-reset per bulan PER jenis_stok (bukan gabungan).
     */
    public static function nomorBerikutnya(string $jenisStok, mixed $tanggal): string
    {
        $kodeJenis = $jenisStok === 'hasil_sablon' ? 'OPS' : 'OPC';
        $tgl = $tanggal ? Carbon::parse($tanggal) : Carbon::now();
        $prefix = $kodeJenis . '/' . $tgl->format('ym') . '/';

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
        return $this->hasMany(OpnamePotonganDetail::class);
    }

    public function getSudahSelesaiAttribute(): bool
    {
        return $this->status === 'selesai';
    }

    /**
     * Isi baris detail untuk SEMUA varian (atau varian milik brand terpilih), skip varian
     * yang barisnya sudah ada. stok_sistem diambil dari layer yang sesuai jenis_stok opname
     * ini -- lewat ArtikelVariant::scopeWithStokPotongan() (tanpa N+1), BUKAN panggil
     * accessor per varian.
     *
     * @return int jumlah baris baru yang ditambahkan
     */
    public function generateDetail(): int
    {
        if ($this->sudah_selesai) {
            throw new RuntimeException('Opname yang sudah selesai tidak bisa di-generate ulang.');
        }

        $sudahAda = $this->details()->pluck('artikel_variant_id')->all();

        $query = ArtikelVariant::query()->withStokPotongan();

        if ($this->brand_id) {
            $query->whereHas('artikel', fn (Builder $q) => $q->where('brand_id', $this->brand_id));
        }

        $ditambah = 0;

        foreach ($query->get() as $variant) {
            if (in_array($variant->id, $sudahAda, true)) {
                continue;
            }

            $stokSistem = $this->jenis_stok === 'hasil_sablon'
                ? ArtikelVariant::hitungSisaStokHasilSablonDari($variant)
                : ArtikelVariant::hitungSisaStokHasilCuttingDari($variant);

            $this->details()->create([
                'artikel_variant_id' => $variant->id,
                'stok_sistem' => $stokSistem,
                'stok_fisik' => null,
            ]);

            $ditambah++;
        }

        return $ditambah;
    }

    /**
     * Finalisasi opname -- pola sama persis StokOpname::selesaikan(), snapshot ulang stok
     * sistem (layer sesuai jenis_stok opname ini) sebelum dibandingkan ke stok_fisik.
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
                $detail->penyesuaianPotongans()->delete();

                $sistem = $detail->artikelVariant
                    ? ($this->jenis_stok === 'hasil_sablon'
                        ? $detail->artikelVariant->sisa_stok_hasil_sablon
                        : $detail->artikelVariant->sisa_stok_hasil_cutting)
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

                PenyesuaianPotongan::create([
                    'artikel_variant_id' => $detail->artikel_variant_id,
                    'jenis_stok' => $this->jenis_stok,
                    'opname_potongan_detail_id' => $detail->id,
                    'tanggal' => $this->tanggal,
                    'arah' => $selisih > 0 ? 'masuk' : 'keluar',
                    'jumlah_pcs' => abs($selisih),
                    'kategori' => PenyesuaianPotongan::KATEGORI_OPNAME,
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
     * Batalkan opname yang sudah selesai -- pola sama persis StokOpname::batalkan().
     */
    public function batalkan(): void
    {
        if (! $this->sudah_selesai) {
            throw new RuntimeException('Hanya opname berstatus "selesai" yang bisa dibatalkan.');
        }

        DB::transaction(function (): void {
            PenyesuaianPotongan::query()
                ->whereIn('opname_potongan_detail_id', $this->details()->pluck('id'))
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
