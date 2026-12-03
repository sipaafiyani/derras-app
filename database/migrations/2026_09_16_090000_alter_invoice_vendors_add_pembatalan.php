<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Fitur "Batalkan Invoice" -- pola sama dengan invoice_brands.dibatalkan_at ("batalkan"
     * dipilih ketimbang hapus untuk invoice yang lahir dari data transaksi nyata, lihat
     * dokblok migration alter_invoice_brands_add_pembatalan). Beda dari sisi brand: di sini
     * TIDAK ada kolom alasan_pembatalan -- user tidak memintanya untuk fitur ini, cukup
     * dibatalkan_at saja sebagai penanda.
     */
    public function up(): void
    {
        Schema::table('invoice_vendors', function (Blueprint $table) {
            $table->timestamp('dibatalkan_at')->nullable()->after('keterangan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoice_vendors', function (Blueprint $table) {
            $table->dropColumn('dibatalkan_at');
        });
    }
};
