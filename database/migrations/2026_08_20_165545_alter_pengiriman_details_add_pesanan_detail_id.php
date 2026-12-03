<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('pengiriman_details', function (Blueprint $table) {
            $table->foreignId('pesanan_detail_id')
                ->nullable()
                ->after('pengiriman_id')
                ->constrained('pesanan_details');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pengiriman_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pesanan_detail_id');
        });
    }
};
