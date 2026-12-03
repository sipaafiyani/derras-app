<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Pesanan merekam PO/permintaan resmi dari brand -- 2 kolom tambahan supaya benar-benar
     * mewakili dokumen PO asli, bukan cuma catatan internal:
     * - nomor_po_brand: nomor referensi PO versi brand sendiri (format bebas, beda-beda tiap
     *   brand -- text biasa, bukan auto-generate seperti no_surat_jalan/nomor_tagihan).
     * - dokumen_po: path file lampiran (PDF/foto/Excel PO asli dari brand), pola sama persis
     *   dengan bukti_transfer di pembayarans.
     * Keduanya nullable -- PO lama/lisan yang tidak punya nomor atau dokumen resmi tetap
     * bisa diinput tanpa dipaksa isi.
     */
    public function up(): void
    {
        Schema::table('pesanans', function (Blueprint $table) {
            $table->string('nomor_po_brand')->nullable()->after('brand_id');
            $table->string('dokumen_po')->nullable()->after('catatan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pesanans', function (Blueprint $table) {
            $table->dropColumn(['nomor_po_brand', 'dokumen_po']);
        });
    }
};
