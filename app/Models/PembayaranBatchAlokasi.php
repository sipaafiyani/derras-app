<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alokasi FIFO otomatis dari SATU Pembayaran Mode Nominal tingkat BATCH (tagihan_brand_id
 * terisi, lihat Pembayaran::booted()) ke invoice-invoice anggota batch itu -- dibuat
 * otomatis (BUKAN diinput manual lewat form manapun) oleh
 * Pembayaran::alokasikanNominalBatchKeInvoice() setiap kali Pembayaran nominal-batch baru
 * dibuat. Lihat dokblok lengkap kenapa tabel ini perlu ada di migration
 * create_pembayaran_batch_alokasis_table.
 */
class PembayaranBatchAlokasi extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'pembayaran_batch_alokasis';

    protected $fillable = [
        'pembayaran_id',
        'invoice_brand_id',
        'nominal',
    ];

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }

    public function invoiceBrand(): BelongsTo
    {
        return $this->belongsTo(InvoiceBrand::class);
    }
}
