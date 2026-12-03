<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Pola sama persis dengan
     * alter_produksi_harians_add_pesanan_id.
     */
    public function up(): void
    {
        Schema::table('produksi_eksternals', function (Blueprint $table) {
            $table->foreignId('pesanan_id')
                ->nullable()
                ->after('target_produksi_id')
                ->constrained('pesanans');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('produksi_eksternals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pesanan_id');
        });
    }
};
