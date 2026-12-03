<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * target_produksi_id TERPISAH dari pesanan_id (ditambahkan di migration alter lain
     * setelah ini) -- keduanya independen, satu baris produksi_harian bisa saja
     * menunjuk salah satu, keduanya, atau tidak dua-duanya.
     */
    public function up(): void
    {
        Schema::table('produksi_harians', function (Blueprint $table) {
            $table->foreignId('target_produksi_id')
                ->nullable()
                ->after('artikel_id')
                ->constrained('target_produksis');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('produksi_harians', function (Blueprint $table) {
            $table->dropConstrainedForeignId('target_produksi_id');
        });
    }
};
