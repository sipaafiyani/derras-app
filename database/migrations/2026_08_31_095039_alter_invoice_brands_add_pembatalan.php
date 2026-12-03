<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * "Batalkan" (bukan hapus) untuk InvoiceBrand -- invoice ini biasanya lahir 1:1 dari
     * Pengiriman nyata (barang benar-benar sudah dikirim), jadi menghapusnya begitu saja
     * kurang tepat secara bisnis. dibatalkan_at nullable & REVERSIBLE (diisi ulang null lagi
     * = "Aktifkan Kembali") -- lihat InvoiceBrand::getSudahDibatalkanAttribute()/
     * alasanTidakBisaDibatalkan().
     */
    public function up(): void
    {
        Schema::table('invoice_brands', function (Blueprint $table) {
            $table->timestamp('dibatalkan_at')->nullable()->after('keterangan');
            $table->text('alasan_pembatalan')->nullable()->after('dibatalkan_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoice_brands', function (Blueprint $table) {
            $table->dropColumn(['dibatalkan_at', 'alasan_pembatalan']);
        });
    }
};
