<?php

namespace Tests\Feature;

use App\Filament\Resources\Pesanans\Pages\CreatePesanan;
use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Bahan;
use App\Models\Brand;
use App\Models\Pesanan;
use App\Models\Ukuran;
use App\Models\User;
use App\Models\Warna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regression test field baru di PesananForm (modul Cutting & Sablon, Tahap 2): artikel_id/
 * warna_id/jumlah_roll di header + repeater pesananBahans, termasuk validasi total roll
 * semua bahan tidak boleh melebihi jumlah_roll header.
 */
class PesananCuttingSablonFieldsTest extends TestCase
{
    use RefreshDatabase;

    private function seedMasterData(): array
    {
        $brand = Brand::create(['nama_brand' => 'Matahari Grup']);
        $artikel = Artikel::create([
            'brand_id' => $brand->id,
            'nama_artikel' => 'Jaket Varsity B',
            'upah_jahit_per_pcs' => 5000,
            'harga_jual_per_pcs' => 75000,
            'berlaku_mulai' => now()->toDateString(),
        ]);
        $warna = Warna::create(['nama_warna' => 'Hitam-Abu']);
        $ukuran = Ukuran::create(['nama_ukuran' => 'M']);
        // Select "Warna" di header cuma menawarkan warna yang SUDAH dipakai artikel ini
        // lewat artikel_variants (ArtikelVariantCascade::opsiWarna) -- variant ini juga
        // dipakai sebagai baris "Item Pesanan" (details, tetap wajib minimal 1 baris).
        $variant = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukuran->id]);
        $bahanHitam = Bahan::create(['nama_bahan' => 'Katun Combed - Hitam', 'satuan' => 'roll']);
        $bahanAbu = Bahan::create(['nama_bahan' => 'Katun Combed - Abu', 'satuan' => 'roll']);

        return compact('brand', 'artikel', 'warna', 'variant', 'bahanHitam', 'bahanAbu');
    }

    public function test_simpan_pesanan_dengan_artikel_warna_jumlah_roll_dan_bahan_majemuk(): void
    {
        $this->actingAs(User::factory()->create());
        ['brand' => $brand, 'artikel' => $artikel, 'warna' => $warna, 'variant' => $variant, 'bahanHitam' => $bahanHitam, 'bahanAbu' => $bahanAbu] = $this->seedMasterData();

        Livewire::test(CreatePesanan::class)
            ->fillForm([
                'brand_id' => $brand->id,
                'tanggal_pesan' => now()->toDateString(),
                'artikel_id' => $artikel->id,
                'warna_id' => $warna->id,
                'jumlah_roll' => 20,
                'pesananBahans' => [
                    ['bahan_id' => $bahanHitam->id, 'jumlah_roll' => 12],
                    ['bahan_id' => $bahanAbu->id, 'jumlah_roll' => 8],
                ],
                'details' => [
                    ['artikel_id_filter' => $artikel->id, 'warna_filter_id' => $warna->id, 'artikel_variant_id' => $variant->id, 'jumlah_dipesan' => 10],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $pesanan = Pesanan::where('brand_id', $brand->id)->first();
        $this->assertNotNull($pesanan);
        $this->assertSame($artikel->id, $pesanan->artikel_id);
        $this->assertSame($warna->id, $pesanan->warna_id);
        $this->assertSame(20, $pesanan->jumlah_roll);
        $this->assertSame(2, $pesanan->pesananBahans()->count());
        $this->assertSame(20, (int) $pesanan->pesananBahans()->sum('jumlah_roll'));
    }

    public function test_total_roll_bahan_tidak_boleh_melebihi_jumlah_roll_header(): void
    {
        $this->actingAs(User::factory()->create());
        ['brand' => $brand, 'artikel' => $artikel, 'warna' => $warna, 'variant' => $variant, 'bahanHitam' => $bahanHitam, 'bahanAbu' => $bahanAbu] = $this->seedMasterData();

        Livewire::test(CreatePesanan::class)
            ->fillForm([
                'brand_id' => $brand->id,
                'tanggal_pesan' => now()->toDateString(),
                'artikel_id' => $artikel->id,
                'warna_id' => $warna->id,
                'jumlah_roll' => 10,
                'pesananBahans' => [
                    ['bahan_id' => $bahanHitam->id, 'jumlah_roll' => 7],
                    ['bahan_id' => $bahanAbu->id, 'jumlah_roll' => 8],
                ],
                'details' => [
                    ['artikel_id_filter' => $artikel->id, 'warna_filter_id' => $warna->id, 'artikel_variant_id' => $variant->id, 'jumlah_dipesan' => 10],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(0, Pesanan::where('brand_id', $brand->id)->count());
    }
}
