<?php
namespace Tests\Feature;
use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\Ukuran;
use App\Models\User;
use App\Models\Warna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TotalQtyTest extends TestCase
{
    use RefreshDatabase;

    public function test_total_qty_dijumlah_dan_sinkron_saat_hapus(): void
    {
        $this->actingAs(User::factory()->create());
        $brand = Brand::create(['nama_brand' => 'Kremlin']);
        $artikel = Artikel::create(['brand_id' => $brand->id, 'nama_artikel' => 'Blasted', 'upah_jahit_per_pcs' => 10000, 'harga_jual_per_pcs' => 150000, 'berlaku_mulai' => now()->toDateString()]);
        $warna = Warna::create(['nama_warna' => 'Hitam']);
        $ukL = Ukuran::create(['nama_ukuran' => 'L']);
        $ukXL = Ukuran::create(['nama_ukuran' => 'XL']);
        $varL = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukL->id]);
        $varXL = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukXL->id]);

        $c = Livewire::test(\App\Filament\Resources\Pengirimen\Pages\CreatePengiriman::class)
            ->fillForm([
                'brand_id' => $brand->id,
                'tanggal_kirim' => now()->toDateString(),
                'details' => [
                    ['artikel_id_filter' => $artikel->id, 'warna_filter_id' => $warna->id, 'artikel_variant_id' => $varL->id, 'jumlah_dikirim' => '1.250'],
                    ['artikel_id_filter' => $artikel->id, 'warna_filter_id' => $warna->id, 'artikel_variant_id' => $varXL->id, 'jumlah_dikirim' => '750'],
                ],
            ]);

        $this->assertStringContainsString('2.000 pcs', $c->html());

        $keys = array_keys($c->get('data')['details']);
        $c->callFormComponentAction('details', 'delete', arguments: ['item' => $keys[1]]);

        $this->assertStringContainsString('1.250 pcs', $c->html());
        $this->assertStringNotContainsString('2.000 pcs', $c->html());
    }
}
