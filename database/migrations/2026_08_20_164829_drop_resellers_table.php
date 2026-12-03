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
        // Reseller sudah tidak dipakai lagi -- konsepnya digabung ke Brand (lihat migration
        // alter_pengirimans_replace_reseller_with_brand yang jalan sebelum ini).
        Schema::dropIfExists('resellers');
    }

    /**
     * Reverse the migrations.
     *
     * Catatan: hanya mengembalikan struktur tabel, bukan datanya (data reseller lama
     * sudah "diserap" jadi baris Brand oleh migration sebelumnya dan tidak diinvers balik).
     */
    public function down(): void
    {
        Schema::create('resellers', function (Blueprint $table) {
            $table->id();
            $table->string('nama_toko');
            $table->string('alamat')->nullable();
            $table->string('kontak')->nullable();
            $table->timestamps();
        });
    }
};
