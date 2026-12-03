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
        Schema::create('periode_pembayaran_subkontraktors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subkontraktor_id')->constrained('subkontraktors');
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->decimal('total_bayar', 12, 2);
            $table->string('status')->default('draft');
            $table->timestamps();
            // Nama index diberikan eksplisit -- nama otomatis Laravel untuk kombinasi 3
            // kolom di tabel ini melebihi batas 64 karakter identifier MySQL (error 1059).
            $table->unique(
                ['subkontraktor_id', 'tanggal_mulai', 'tanggal_selesai'],
                'periode_pembayaran_subkontraktors_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('periode_pembayaran_subkontraktors');
    }
};
