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
        Schema::table('pengirimans', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable()->after('reseller_id')->constrained('brands');
        });

        // Klarifikasi model bisnis: Reseller & Brand sekarang dianggap satu entitas yang sama.
        // Backfill: setiap Reseller yang masih dipakai di pengirimans diubah jadi Brand baru
        // (menyalin nama_toko -> nama_brand, kontak -> kontak), lalu pengiriman di-repoint
        // ke Brand hasil konversi tsb.
        $resellerIdToBrandId = [];

        DB::table('pengirimans')
            ->whereNotNull('reseller_id')
            ->distinct()
            ->pluck('reseller_id')
            ->each(function (int $resellerId) use (&$resellerIdToBrandId): void {
                $reseller = DB::table('resellers')->find($resellerId);

                if (! $reseller) {
                    return;
                }

                $resellerIdToBrandId[$resellerId] = DB::table('brands')->insertGetId([
                    'nama_brand' => $reseller->nama_toko,
                    'kontak' => $reseller->kontak,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

        foreach ($resellerIdToBrandId as $resellerId => $brandId) {
            DB::table('pengirimans')->where('reseller_id', $resellerId)->update(['brand_id' => $brandId]);
        }

        Schema::table('pengirimans', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable(false)->change();
            $table->dropConstrainedForeignId('reseller_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Catatan: reseller_id dikembalikan sebagai kolom nullable tanpa backfill data
     * (konversi Brand -> Reseller tidak bisa diinvers dengan aman: satu Brand hasil
     * merge dari beberapa sumber, atau Brand yang dibuat manual setelah migration ini,
     * tidak punya padanan Reseller yang jelas). Ini murni pemulihan struktur skema.
     */
    public function down(): void
    {
        Schema::table('pengirimans', function (Blueprint $table) {
            $table->foreignId('reseller_id')->nullable()->after('id')->constrained('resellers');
        });

        Schema::table('pengirimans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('brand_id');
        });
    }
};
