<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * warna_id di artikel_variants dilonggarkan jadi nullable -- mengakomodasi artikel
     * "polos" tanpa pilihan warna sama sekali (mis. bahan mentah/sample tanpa varian warna).
     * MURNI perubahan nullability, TIDAK ADA data existing yang disentuh -- 146 baris
     * artikel_variants yang sudah ada semuanya sudah punya warna_id terisi (diverifikasi
     * manual sebelum migration ini dibuat), jadi tidak ada perubahan nilai sama sekali,
     * cuma constraint NOT NULL yang dilepas untuk baris BARU ke depannya.
     *
     * ->foreignId('warna_id')->nullable()->change() SENGAJA tidak perlu doctrine/dbal --
     * dicek dulu (composer show doctrine/dbal -> "not found"), lalu dikonfirmasi Laravel 13
     * punya native compileChange() di semua grammar (MySQL/SQLite/Postgres/SqlServer, lihat
     * vendor/laravel/framework/.../Schema/Grammars/MySqlGrammar.php::compileChange()) --
     * pola yang sama sudah dipakai & terbukti jalan di migration
     * alter_pembayarans_and_details_relax_not_null_for_batch &
     * alter_tagihan_brands_relax_tanggal_mulai_selesai_for_batch (session sebelumnya).
     *
     * FK constraint (artikel_variants_warna_id_foreign -> warnas.id, ON DELETE/UPDATE NO
     * ACTION) TIDAK ikut berubah -- ALTER TABLE ... MODIFY COLUMN di MySQL murni mengubah
     * nullability/tipe kolom, tidak menyentuh definisi foreign key constraint yang sudah
     * ada sama sekali (diverifikasi lewat information_schema.REFERENTIAL_CONSTRAINTS
     * sebelum & sesudah migration ini dijalankan).
     */
    public function up(): void
    {
        Schema::table('artikel_variants', function (Blueprint $table) {
            $table->foreignId('warna_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * TIDAK aman di-rollback begitu saja kalau sudah ada baris warna_id NULL yang dibuat
     * setelah migration ini jalan (NOT NULL akan menolak baris itu) -- di luar scope,
     * ditangani manual kalau memang perlu rollback nanti (backfill/hapus baris null dulu).
     */
    public function down(): void
    {
        Schema::table('artikel_variants', function (Blueprint $table) {
            $table->foreignId('warna_id')->nullable(false)->change();
        });
    }
};
