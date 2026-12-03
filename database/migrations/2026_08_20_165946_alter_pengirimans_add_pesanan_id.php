<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Kolom ini tidak eksplisit disebut di daftar migration BAGIAN 3, tapi dibutuhkan supaya
     * fillable `pesanan_id` + relasi belongsTo(Pesanan) di model Pengiriman benar-benar
     * fungsional (dikonfirmasi dulu ke user sebelum ditambahkan).
     */
    public function up(): void
    {
        Schema::table('pengirimans', function (Blueprint $table) {
            $table->foreignId('pesanan_id')
                ->nullable()
                ->after('brand_id')
                ->constrained('pesanans');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pengirimans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pesanan_id');
        });
    }
};
