<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Menambal bug: Pembayaran Mode Nominal yang menyasar tagihan_brand_id (bayar lump-sum
     * ke SELURUH batch, lihat Pembayaran::booted()) sebelumnya TIDAK PERNAH membuat baris
     * apa pun yang terhubung ke InvoiceBrand anggotanya -- akibatnya
     * InvoiceBrand::getTotalDibayarAttribute() untuk kelima invoice anggota tetap 0
     * (status "Belum Dibayar") padahal TagihanBrandRecord::getTotalDibayarAttribute()
     * sendiri (dihitung independen, langsung dari tabel pembayarans) sudah menunjukkan
     * "Lunas". Tabel ini mencatat ALOKASI FIFO nominal batch itu ke invoice-invoice
     * anggotanya (dibuat otomatis oleh Pembayaran::booted(), lihat method
     * alokasikanNominalBatchKeInvoice()), supaya InvoiceBrand::getTotalDibayarAttribute()
     * punya sumber ke-4 yang bisa dibaca -- TIDAK MENGUBAH struktur pembayarans/
     * pembayaran_details yang sudah ada sama sekali.
     *
     * unique(pembayaran_id, invoice_brand_id) -- 1 Pembayaran cuma boleh punya SATU baris
     * alokasi per invoice (bukan berarti 1 invoice cuma bisa dapat alokasi dari 1
     * Pembayaran -- batch bisa dibayar bertahap lewat beberapa Pembayaran Mode Nominal
     * berturut-turut, tiap Pembayaran punya alokasinya sendiri).
     *
     * pembayaran_id cascadeOnDelete() -- pola SAMA PERSIS dengan pembayaran_details.pembayaran_id
     * (kalau Pembayaran-nya dihapus/DeleteAction, baris alokasi turunannya ikut hilang,
     * bukan mengunci penghapusan Pembayaran). invoice_brand_id SENGAJA restrict on delete
     * (default constrained()) -- pola sama dengan pembayaran_details.invoice_brand_id:
     * InvoiceBrand yang masih punya riwayat alokasi batch tidak boleh terhapus begitu saja.
     */
    public function up(): void
    {
        Schema::create('pembayaran_batch_alokasis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pembayaran_id')->constrained('pembayarans')->cascadeOnDelete();
            $table->foreignId('invoice_brand_id')->constrained('invoice_brands');
            $table->decimal('nominal', 12, 2);
            $table->timestamps();

            $table->unique(['pembayaran_id', 'invoice_brand_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pembayaran_batch_alokasis');
    }
};
