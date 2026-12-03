<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/**
 * Satu transaksi pembayaran KE vendor -- paralel Pembayaran (ke brand), LEBIH SEDERHANA
 * karena cuma SATU target (invoice_vendor_id, tidak ada konsep batch seperti
 * tagihan_brand_id di sisi brand). Sama seperti Pembayaran, cuma boleh pakai SATU mode:
 * - 'per_item': granular, lewat Repeater "Alokasi Pembayaran" -> membuat baris
 *   PembayaranVendorDetail (pilih InvoiceVendorDetail spesifik + qty). nominal_langsung
 *   selalu null.
 * - 'nominal' (default): bayar sejumlah nominal langsung ke tagihan, TANPA rincian per item
 *   -- nominal_langsung terisi, TIDAK ADA PembayaranVendorDetail dibuat.
 */
class PembayaranVendor extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'pembayaran_vendors';

    protected $fillable = [
        'invoice_vendor_id',
        'tanggal_bayar',
        'metode_bayar',
        'bukti_transfer',
        'keterangan',
        'mode',
        'nominal_langsung',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (PembayaranVendor $pembayaranVendor) {
            $pembayaranVendor->created_by ??= auth()->id();
            $pembayaranVendor->mode ??= 'nominal';

            $invoiceVendor = InvoiceVendor::find($pembayaranVendor->invoice_vendor_id);

            if (! $invoiceVendor) {
                throw new RuntimeException('Tagihan (invoice_vendor) tidak ditemukan.');
            }

            // Jaga integritas mode di level model (bukan cuma di form) -- pola sama persis
            // dengan Pembayaran::booted().
            if ($pembayaranVendor->mode === 'nominal') {
                if (blank($pembayaranVendor->nominal_langsung) || (float) $pembayaranVendor->nominal_langsung <= 0) {
                    throw new RuntimeException('Mode Nominal wajib mengisi nominal_langsung lebih dari 0.');
                }

                $alasan = static::alasanTidakBisaDisimpanNominal($invoiceVendor, (float) $pembayaranVendor->nominal_langsung);

                if ($alasan !== null) {
                    throw new RuntimeException($alasan);
                }
            } elseif (filled($pembayaranVendor->nominal_langsung)) {
                throw new RuntimeException('Mode Per Item tidak boleh mengisi nominal_langsung.');
            }
        });
    }

    /**
     * Validasi overpayment Mode Nominal -- pola sama persis dengan
     * Pembayaran::alasanTidakBisaDisimpanNominal(): dipakai closure ->rule() di form Filament
     * DAN model event 'creating' di atas sebagai backup, satu sumber kebenaran untuk
     * keduanya.
     *
     * @return string|null Pesan error kalau tidak valid, null kalau aman disimpan.
     */
    public static function alasanTidakBisaDisimpanNominal(
        InvoiceVendor $invoiceVendor,
        float $nominalLangsung,
        ?int $abaikanId = null,
    ): ?string {
        if ($nominalLangsung <= 0) {
            return 'Nominal harus lebih dari 0.';
        }

        $totalDibayarSaatIni = $invoiceVendor->total_dibayar;

        if ($abaikanId) {
            $nominalLamaBarisIni = (float) (static::query()->where('id', $abaikanId)->value('nominal_langsung') ?? 0);
            $totalDibayarSaatIni -= $nominalLamaBarisIni;
        }

        $sisaTagihan = max(0.0, $invoiceVendor->total_tagihan - $totalDibayarSaatIni);

        if ($nominalLangsung > $sisaTagihan) {
            return 'Melebihi sisa tagihan. Sisa tagihan ' . $invoiceVendor->nomor . ': Rp '
                . number_format($sisaTagihan, 0, ',', '.') . '.';
        }

        return null;
    }

    public function invoiceVendor(): BelongsTo
    {
        return $this->belongsTo(InvoiceVendor::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(PembayaranVendorDetail::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * SENGAJA tidak ada kolom nominal_total statis -- selalu dihitung, pola sama dengan
     * Pembayaran::getTotalNominalAttribute().
     */
    public function getTotalNominalAttribute(): float
    {
        if ($this->mode === 'nominal') {
            return (float) $this->nominal_langsung;
        }

        return (float) $this->details()->sum('nominal');
    }

    public function getTotalQtyAttribute(): int
    {
        if ($this->mode === 'nominal') {
            return 0;
        }

        return (int) $this->details()->sum('qty');
    }
}
