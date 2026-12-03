<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Pola sama persis dengan
     * alter_produksi_harians_add_target_produksi_id.
     */
    public function up(): void
    {
        Schema::table('produksi_eksternals', function (Blueprint $table) {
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
        Schema::table('produksi_eksternals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('target_produksi_id');
        });
    }
};
