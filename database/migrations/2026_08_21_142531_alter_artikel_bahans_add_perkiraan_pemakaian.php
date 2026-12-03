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
        Schema::table('artikel_bahans', function (Blueprint $table) {
            // Presisi lebih tinggi (12,4 bukan 12,2 seperti kolom uang) karena pemakaian
            // per pcs sering berupa pecahan, mis. 1.5 meter kain per pcs.
            $table->decimal('perkiraan_pemakaian_per_pcs', 12, 4)->nullable()->after('bahan_id');
            $table->text('catatan_perkiraan')->nullable()->after('perkiraan_pemakaian_per_pcs');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artikel_bahans', function (Blueprint $table) {
            $table->dropColumn(['perkiraan_pemakaian_per_pcs', 'catatan_perkiraan']);
        });
    }
};
