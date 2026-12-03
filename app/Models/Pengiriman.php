<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use RuntimeException;

class Pengiriman extends Model
{
    // Tanpa ini, Eloquent menebak nama tabel dari Str::plural('Pengiriman'), yang secara
    // keliru mengikuti pola bahasa Inggris "man" -> "men" dan menghasilkan "pengirimen"
    // alih-alih "pengirimans" (nama tabel sesuai migration).
    protected $table = 'pengirimans';

    protected $fillable = [
        'brand_id',
        'pesanan_id',
        'tanggal_kirim',
        'no_surat_jalan',
        'urutan_harian',
        'catatan',
    ];

    protected static function booted(): void
    {
        static::creating(function (Pengiriman $pengiriman) {
            // urutan_harian & no_surat_jalan cuma di-generate otomatis kalau belum diisi
            // manual -- Pengiriman LAMA (sebelum fitur ini) tidak pernah kena hook ini sama
            // sekali (sudah tersimpan, tidak lewat 'creating' lagi), jadi tidak ada risiko
            // menimpa data lama. Guard blank() ini juga menjaga: kalau suatu saat ada
            // seeder/import yang sengaja mengisi no_surat_jalan manual, hook ini tidak
            // memaksa timpa.
            if (filled($pengiriman->no_surat_jalan)) {
                return;
            }

            $tanggal = Carbon::parse($pengiriman->tanggal_kirim)->toDateString();
            $urutan = static::urutanHarianBerikutnya($tanggal);

            if ($urutan > 99) {
                throw new RuntimeException(
                    "Batas maksimal 99 pengiriman per hari sudah tercapai untuk tanggal {$tanggal}."
                );
            }

            $pengiriman->urutan_harian = $urutan;
            $pengiriman->no_surat_jalan = static::formatNoSuratJalan($tanggal, $urutan);
        });
    }

    /**
     * Nomor urut pengiriman berikutnya untuk satu tanggal (1-based).
     */
    public static function urutanHarianBerikutnya(string $tanggal): int
    {
        $tanggal = Carbon::parse($tanggal)->toDateString();

        return (int) (static::where('tanggal_kirim', $tanggal)->max('urutan_harian') ?? 0) + 1;
    }

    /**
     * Format nomor surat jalan: DRS/SJ/{yymmdd}{urutan 2 digit}.
     */
    public static function formatNoSuratJalan(string $tanggal, int $urutan): string
    {
        return 'DRS/SJ/' . Carbon::parse($tanggal)->format('ymd') . str_pad((string) $urutan, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Preview nomor surat jalan yang AKAN dibuat untuk tanggal tertentu -- dipakai di form
     * (field readonly). Nomor FINAL tetap di-generate ulang di booted() saat disimpan
     * (guard race condition kalau ada 2 pengiriman dibuat hampir bersamaan).
     */
    public static function previewNoSuratJalan(?string $tanggalKirim): ?string
    {
        if (blank($tanggalKirim)) {
            return null;
        }

        $tanggal = Carbon::parse($tanggalKirim)->toDateString();

        return static::formatNoSuratJalan($tanggal, static::urutanHarianBerikutnya($tanggal));
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(PengirimanDetail::class);
    }

    /**
     * InvoiceBrand yang di-generate LANGSUNG dari pengiriman ini (alur baru -- 1 Pengiriman
     * = paling banyak 1 InvoiceBrand, lihat unique(pengiriman_id) di migration
     * alter_invoice_brands_add_pengiriman_id). InvoiceBrand LAMA (dibuat manual, tidak
     * terikat 1 Pengiriman spesifik) tidak akan match relasi ini (pengiriman_id-nya null).
     */
    public function invoiceBrand(): HasOne
    {
        return $this->hasOne(InvoiceBrand::class, 'pengiriman_id');
    }

    /**
     * Total nilai = jumlah subtotal dari seluruh detail pengiriman.
     */
    public function getTotalNilaiAttribute(): float
    {
        return (float) $this->details()->sum('subtotal');
    }

    /**
     * Cek apakah pengiriman ini masih boleh dihapus. Ditolak kalau InvoiceBrand yang
     * otomatis ke-generate darinya (lihat invoiceBrand()) masih ada -- BUKAN cuma kalau
     * sudah dibayar/tergabung batch: invoice_brand_details.pengiriman_detail_id RESTRICT on
     * delete (bukan cascade), jadi mencoba hapus Pengiriman selagi InvoiceBrand-nya masih
     * ada akan menabrak FK constraint mentah di SQL (baris pengiriman_details tidak bisa
     * ikut cascade terhapus). Urutan yang benar: hapus dulu InvoiceBrand-nya (sendiri sudah
     * dijaga InvoiceBrand::alasanTidakBisaDihapus() -- ditolak kalau sudah ada pembayaran),
     * baru Pengiriman ini bisa dihapus.
     *
     * Sebelum perbaikan ini, hapus Pengiriman SAMA SEKALI tidak ada guard di UI.
     *
     * @return string|null Alasan kenapa tidak bisa dihapus, atau null kalau aman dihapus.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        if (! $this->invoiceBrand) {
            return null;
        }

        return 'Pengiriman "' . $this->no_surat_jalan . '" masih punya invoice ("' . $this->invoiceBrand->nomor_tagihan
            . '") terkait, jadi tidak bisa dihapus. Hapus invoice tersebut dulu (lewat halaman Invoice Brand), baru'
            . ' pengiriman ini bisa dihapus.';
    }
}
