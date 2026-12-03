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
        Schema::create('pemakaian_bahan_harians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bahan_id')->constrained('bahans');
            $table->date('tanggal');
            // Presisi 12,4 -- sama seperti pembelian_bahans.jumlah dan
            // artikel_bahans.perkiraan_pemakaian_per_pcs (pemakaian bahan baku sering
            // berupa pecahan, mis. 12.75 meter).
            $table->decimal('jumlah_pakai', 12, 4);
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pemakaian_bahan_harians');
    }
};
