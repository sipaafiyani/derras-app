<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pivot murni (id + FK + timestamps, tidak ada kolom data lain) yang menghubungkan
 * TagihanBrandRecord (tabel tagihan_brands, baris "batch invoice" -- lihat dokblok di sana)
 * dengan InvoiceBrand yang tergabung di dalamnya. 1 InvoiceBrand cuma boleh masuk ke 1
 * TagihanBrandRecord (unique(invoice_brand_id) di migration create_tagihan_brand_invoices_table).
 */
class TagihanBrandInvoice extends Model
{
    // Deklarasi eksplisit -- lihat catatan wajib $table di SubkontraktorArtikelHarga::$table.
    protected $table = 'tagihan_brand_invoices';

    protected $fillable = [
        'tagihan_brand_id',
        'invoice_brand_id',
    ];

    public function tagihanBrand(): BelongsTo
    {
        return $this->belongsTo(TagihanBrandRecord::class, 'tagihan_brand_id');
    }

    public function invoiceBrand(): BelongsTo
    {
        return $this->belongsTo(InvoiceBrand::class, 'invoice_brand_id');
    }
}
