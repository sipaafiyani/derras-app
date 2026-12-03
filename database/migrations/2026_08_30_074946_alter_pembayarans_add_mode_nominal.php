<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Mode "Nominal" -- alternatif dari Mode "Per Item" yang sudah ada (Repeater "Alokasi
     * Pembayaran", pilih PengirimanDetail spesifik + qty). Satu Pembayaran cuma boleh pakai
     * SATU mode (tidak dicampur) -- kolom mode menentukan mana yang berlaku:
     * - 'per_item' (default, sesuai perilaku SEBELUM migration ini ada): proses seperti
     *   sekarang, lewat PembayaranDetail (nominal_langsung selalu null).
     * - 'nominal': bayar sejumlah nominal langsung ke tagihan tanpa rincian per item sama
     *   sekali (nominal_langsung terisi, TIDAK ADA PembayaranDetail dibuat).
     *
     * default('per_item') dipasang di DB (bukan cuma di level aplikasi) supaya baris
     * Pembayaran LAMA yang sudah ada sebelum migration ini otomatis konsisten sebagai
     * 'per_item' tanpa perlu backfill manual.
     */
    public function up(): void
    {
        Schema::table('pembayarans', function (Blueprint $table) {
            $table->string('mode')->default('per_item')->after('invoice_brand_id');
            $table->decimal('nominal_langsung', 12, 2)->nullable()->after('mode');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pembayarans', function (Blueprint $table) {
            $table->dropColumn(['mode', 'nominal_langsung']);
        });
    }
};
