<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('artikels', function (Blueprint $table) {
            $table->string('size')->nullable()->after('warna');
        });

        // Backfill placeholder untuk baris lama (kalau ada) supaya kolom bisa dibuat NOT NULL --
        // pola yang sama seperti migration alter_artikels_replace_kode_artikel_with_warna.
        DB::table('artikels')->whereNull('size')->update(['size' => '-']);

        Schema::table('artikels', function (Blueprint $table) {
            $table->string('size')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artikels', function (Blueprint $table) {
            $table->dropColumn('size');
        });
    }
};
