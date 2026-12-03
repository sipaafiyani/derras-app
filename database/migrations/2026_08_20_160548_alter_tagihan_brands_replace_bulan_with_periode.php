<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tagihan_brands', function (Blueprint $table) {
            $table->date('tanggal_mulai')->nullable()->after('brand_id');
            $table->date('tanggal_selesai')->nullable()->after('tanggal_mulai');
        });

        // Backfill dari kolom 'bulan' lama (kalau ada data) supaya tidak hilang:
        // 1 baris "bulan" lama dianggap 1 bulan kalender penuh (tanggal 1 s/d akhir bulan).
        DB::table('tagihan_brands')->orderBy('id')->each(function (object $row): void {
            $bulan = Carbon::parse($row->bulan);

            DB::table('tagihan_brands')->where('id', $row->id)->update([
                'tanggal_mulai' => $bulan->copy()->startOfMonth()->toDateString(),
                'tanggal_selesai' => $bulan->copy()->endOfMonth()->toDateString(),
            ]);
        });

        Schema::table('tagihan_brands', function (Blueprint $table) {
            $table->date('tanggal_mulai')->nullable(false)->change();
            $table->date('tanggal_selesai')->nullable(false)->change();

            // Dibuat SEBELUM index unique lama dihapus: kolom brand_id (foreign key) selalu
            // butuh minimal satu index yang meng-cover-nya. unique(brand_id, bulan) lama adalah
            // satu-satunya index yang meng-cover brand_id saat ini, jadi index unique baru ini
            // dibuat dulu supaya brand_id tidak pernah tanpa index sama sekali di antara dua step.
            $table->unique(['brand_id', 'tanggal_mulai', 'tanggal_selesai']);
        });

        Schema::table('tagihan_brands', function (Blueprint $table) {
            $table->dropUnique(['brand_id', 'bulan']);
            $table->dropColumn('bulan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tagihan_brands', function (Blueprint $table) {
            $table->date('bulan')->nullable()->after('brand_id');
        });

        DB::table('tagihan_brands')->orderBy('id')->each(function (object $row): void {
            DB::table('tagihan_brands')->where('id', $row->id)->update([
                'bulan' => Carbon::parse($row->tanggal_mulai)->startOfMonth()->toDateString(),
            ]);
        });

        Schema::table('tagihan_brands', function (Blueprint $table) {
            $table->date('bulan')->nullable(false)->change();

            // Sama seperti di up(): buat dulu index unique lama sebelum drop index unique baru,
            // supaya brand_id selalu punya index yang meng-cover-nya.
            $table->unique(['brand_id', 'bulan']);
        });

        Schema::table('tagihan_brands', function (Blueprint $table) {
            $table->dropUnique(['brand_id', 'tanggal_mulai', 'tanggal_selesai']);
            $table->dropColumn(['tanggal_mulai', 'tanggal_selesai']);
        });
    }
};
