<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Satu baris retur untuk SATU InvoiceBrandDetail -- bisa lebih dari satu baris retur untuk
 * InvoiceBrandDetail yang sama (retur bertahap), akumulasinya divalidasi di
 * alasanTidakBisaDisimpan() di bawah supaya total qty_retur tidak pernah melebihi qty asli
 * baris tagihan itu.
 *
 * Kasus retur SETELAH sebagian dibayar SENGAJA TIDAK didukung sama sekali (lihat
 * alasanTidakBisaDisimpan() -- ditolak total kalau qty_dibayar > 0) -- penanganannya manual
 * lewat admin, bukan lewat fitur ini.
 */
class InvoiceBrandDetailRetur extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'invoice_brand_detail_retur';

    protected $fillable = [
        'invoice_brand_detail_id',
        'qty_retur',
        'tanggal_retur',
        'alasan',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (InvoiceBrandDetailRetur $retur) {
            $retur->created_by ??= auth()->id();

            // InvoiceBrandDetail::find() dipakai (bukan $retur->invoiceBrandDetail) supaya
            // selalu baca data TERKINI dari DB -- pola yang sama dengan
            // InvoiceBrandDetail::booted() membaca PengirimanDetail::find().
            $detail = InvoiceBrandDetail::find($retur->invoice_brand_detail_id);

            if (! $detail) {
                throw new RuntimeException('Baris tagihan (invoice_brand_detail) tidak ditemukan.');
            }

            // Backup validasi di level model -- lihat dokblok alasanTidakBisaDisimpan(), yang
            // juga dipakai di form Filament (ReturRelationManager) untuk pesan error yang
            // ramah SEBELUM submit -- pola sama persis dengan
            // InvoiceBrandDetail::alasanTidakBisaDisimpan()/PembayaranDetail::alasanTidakBisaDisimpan().
            $alasan = static::alasanTidakBisaDisimpan($detail, (int) $retur->qty_retur);

            if ($alasan !== null) {
                throw new RuntimeException($alasan);
            }
        });
    }

    public function invoiceBrandDetail(): BelongsTo
    {
        return $this->belongsTo(InvoiceBrandDetail::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Validasi bersama dipakai di DUA tempat sekaligus (satu jadi backup yang lain, bukan
     * cuma dekoratif): closure ->rule() di ReturRelationManager untuk pesan error yang ramah
     * SEBELUM submit, dan di model event 'creating' di atas supaya validasi tetap konsisten
     * berlaku meskipun data masuk lewat jalur lain yang tidak lewat form Filament sama
     * sekali -- pola sama persis dengan InvoiceBrandDetail::alasanTidakBisaDisimpan().
     *
     * $abaikanId disediakan untuk konsistensi sinyal dengan pola alasanTidakBisaDisimpan()
     * lain di project ini (kalau nanti ada kebutuhan edit baris retur) -- SAAT INI selalu
     * null karena ReturRelationManager belum punya EditAction (retur bersifat immutable
     * setelah dibuat, sama seperti PembayaranDetail -- kalau salah input, hapus lalu buat
     * baru).
     *
     * @return string|null Pesan error kalau tidak valid, null kalau aman disimpan.
     */
    public static function alasanTidakBisaDisimpan(
        InvoiceBrandDetail $detail,
        int $qtyRetur,
        ?int $abaikanId = null,
    ): ?string {
        if ($qtyRetur <= 0) {
            return 'Qty retur harus lebih dari 0.';
        }

        // Retur SETELAH sebagian dibayar TIDAK didukung sekarang -- reuse langsung
        // InvoiceBrandDetail::getQtyDibayarAttribute() yang SUDAH ADA, tidak dibuat ulang.
        if ($detail->qty_dibayar > 0) {
            return 'Tidak bisa retur, sebagian tagihan ini sudah dibayar. Hubungi admin untuk penanganan manual.';
        }

        $qtyReturSudahAda = (int) static::query()
            ->where('invoice_brand_detail_id', $detail->id)
            ->when($abaikanId, fn ($query, $id) => $query->where('id', '!=', $id))
            ->sum('qty_retur');

        $qtyEfektifSaatIni = max(0, (int) $detail->qty - $qtyReturSudahAda);

        if ($qtyRetur > $qtyEfektifSaatIni) {
            $namaVarian = $detail->artikelVariant->nama_lengkap;

            return "Qty retur melebihi qty efektif yang tersisa. Qty efektif {$namaVarian} saat ini: {$qtyEfektifSaatIni} pcs.";
        }

        return null;
    }
}
