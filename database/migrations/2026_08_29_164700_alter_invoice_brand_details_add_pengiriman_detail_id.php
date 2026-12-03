<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Ditambahkan NOT NULL langsung (bukan nullable+backfill seperti pola alter lain di
     * project ini) -- baris InvoiceBrandDetail lama (dari alur pilih Artikel->Varian bebas
     * sebelum perubahan ini) TIDAK PUNYA cara valid untuk di-backfill ke pengiriman_detail_id
     * yang benar (tidak ada jejak pengiriman mana yang "seharusnya" jadi sumbernya -- data
     * qty/harga lama murni input manual, tidak pernah tertaut ke pengiriman_details sama
     * sekali). Data lama (1 InvoiceBrand + 2 InvoiceBrandDetail + 1 Pembayaran + 2
     * PembayaranDetail, jelas data development) SUDAH DIHAPUS manual lewat Tinker sebelum
     * migration ini dibuat -- dikonfirmasi ke user, bukan keputusan sepihak diam-diam.
     */
    public function up(): void
    {
        Schema::table('invoice_brand_details', function (Blueprint $table) {
            $table->foreignId('pengiriman_detail_id')
                ->after('invoice_brand_id')
                ->constrained('pengiriman_details');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoice_brand_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pengiriman_detail_id');
        });
    }
};
