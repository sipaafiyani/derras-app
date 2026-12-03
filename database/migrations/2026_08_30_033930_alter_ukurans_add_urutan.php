<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * urutan dipakai untuk mengurutkan Ukuran secara LOGIS (S, M, L, XL, XXL) di semua
     * tempat Ukuran ditampilkan -- sebelumnya selalu urut alfabetis apa adanya (L, M, S,
     * XL), yang salah secara logika ukuran baju. Nullable + default null (bukan wajib
     * diisi) supaya Ukuran custom yang ditambah admin nanti (mis. "One Size", "Fit XL")
     * tetap bisa dibuat tanpa harus mikirin nomor urut, otomatis jatuh ke akhir daftar
     * lewat orderByRaw('urutan IS NULL, urutan ASC, ...') di semua query yang pakai kolom
     * ini (lihat App\Models\Ukuran::scopeUrut()).
     *
     * Nilai kelipatan 10 (bukan 1,2,3,4,5) untuk 5 ukuran standar yang SUDAH ADA di
     * database saat ini (dicek dulu nama persisnya lewat tinker: S, M, L, XL, XXL) --
     * supaya ke depan gampang selipkan ukuran baru di antaranya (mis. "M/L" = 25) tanpa
     * perlu geser ulang angka urutan yang sudah ada.
     */
    public function up(): void
    {
        Schema::table('ukurans', function (Blueprint $table) {
            $table->integer('urutan')->nullable()->default(null)->after('nama_ukuran');
        });

        $urutanStandar = [
            'S' => 10,
            'M' => 20,
            'L' => 30,
            'XL' => 40,
            'XXL' => 50,
        ];

        foreach ($urutanStandar as $namaUkuran => $urutan) {
            DB::table('ukurans')->where('nama_ukuran', $namaUkuran)->update(['urutan' => $urutan]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ukurans', function (Blueprint $table) {
            $table->dropColumn('urutan');
        });
    }
};
