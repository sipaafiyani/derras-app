<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sesi stok opname (hitung fisik). Hasil akhirnya cuma menghasilkan baris
     * penyesuaian_stoks kategori "Koreksi Opname" untuk tiap varian yang selisih --
     * rumus sisa stok TIDAK berubah, opname hanyalah alat yang memproduksi penyesuaian.
     *
     * status:
     * - draft   : masih dihitung, stok_fisik boleh diisi/diubah, belum ada penyesuaian.
     * - selesai : sudah difinalisasi, penyesuaian sudah dibuat, detail read-only.
     */
    public function up(): void
    {
        Schema::create('stok_opnames', function (Blueprint $table) {
            $table->id();
            $table->string('nomor')->unique();
            $table->date('tanggal');
            // null = opname mencakup SEMUA brand; kalau diisi, hanya varian milik brand itu.
            $table->foreignId('brand_id')->nullable()->constrained('brands');
            $table->enum('status', ['draft', 'selesai'])->default('draft');
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('selesai_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stok_opnames');
    }
};
