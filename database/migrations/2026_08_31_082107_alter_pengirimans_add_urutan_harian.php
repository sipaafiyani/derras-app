<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Nomor surat jalan otomatis (format DRS/SJ/yymmdd + urutan 2 digit per hari) --
     * urutan_harian nullable karena Pengiriman LAMA (sebelum migration ini) tidak pernah
     * dihitung urutannya, jangan dipaksa backfill (data lama dibiarkan apa adanya, no
     * surat jalan lama tetap seperti sebelumnya, cuma Pengiriman BARU yang dapat nomor
     * otomatis).
     */
    public function up(): void
    {
        Schema::table('pengirimans', function (Blueprint $table) {
            $table->unsignedTinyInteger('urutan_harian')->nullable()->after('no_surat_jalan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pengirimans', function (Blueprint $table) {
            $table->dropColumn('urutan_harian');
        });
    }
};
