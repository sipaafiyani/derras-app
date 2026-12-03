<?php
namespace Tests\Feature;
use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\Pengiriman;
use App\Models\Ukuran;
use App\Models\User;
use App\Models\Warna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PengirimanFormAdjustTest extends TestCase
{
    use RefreshDatabase;

    private function seedVariant(): array
    {
        $brand = Brand::create(['nama_brand' => 'Kremlin']);
        $artikel = Artikel::create(['brand_id' => $brand->id, 'nama_artikel' => 'Blasted', 'upah_jahit_per_pcs' => 10000, 'harga_jual_per_pcs' => 150000, 'berlaku_mulai' => now()->toDateString()]);
        $warna = Warna::create(['nama_warna' => 'Hitam']);
        $ukuran = Ukuran::create(['nama_ukuran' => 'L']);
        $variant = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukuran->id]);
        return compact('brand', 'artikel', 'warna', 'ukuran', 'variant');
    }

    public function test_no_surat_jalan_preview_terisi_dan_readonly(): void
    {
        $this->actingAs(User::factory()->create());
        $expected = Pengiriman::previewNoSuratJalan(now()->toDateString());
        $this->assertMatchesRegularExpression('#^DRS/SJ/\d{8}$#', $expected);

        Livewire::test(\App\Filament\Resources\Pengirimen\Pages\CreatePengiriman::class)
            ->assertFormFieldIsDisabled('no_surat_jalan')
            ->assertFormSet(['no_surat_jalan' => $expected]);
    }

    public function test_no_surat_jalan_final_di_generate_model_bukan_dari_form(): void
    {
        $this->actingAs(User::factory()->create());
        $d = $this->seedVariant();

        Livewire::test(\App\Filament\Resources\Pengirimen\Pages\CreatePengiriman::class)
            ->fillForm([
                'brand_id' => $d['brand']->id,
                'tanggal_kirim' => '2026-09-10',
                'details' => [[
                    'artikel_id_filter' => $d['artikel']->id,
                    'warna_filter_id' => $d['warna']->id,
                    'artikel_variant_id' => $d['variant']->id,
                    'jumlah_dikirim' => '10',
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pengirimans', [
            'no_surat_jalan' => 'DRS/SJ/26091001',
            'urutan_harian' => 1,
        ]);
    }

    public function test_varian_sama_tidak_bisa_dobel(): void
    {
        $this->actingAs(User::factory()->create());
        $d = $this->seedVariant();

        Livewire::test(\App\Filament\Resources\Pengirimen\Pages\CreatePengiriman::class)
            ->fillForm([
                'brand_id' => $d['brand']->id,
                'tanggal_kirim' => now()->toDateString(),
                'details' => [
                    ['artikel_id_filter' => $d['artikel']->id, 'warna_filter_id' => $d['warna']->id, 'artikel_variant_id' => $d['variant']->id, 'jumlah_dikirim' => '5'],
                    ['artikel_id_filter' => $d['artikel']->id, 'warna_filter_id' => $d['warna']->id, 'artikel_variant_id' => $d['variant']->id, 'jumlah_dikirim' => '3'],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors();

        $this->assertDatabaseCount('pengirimans', 0);
    }

    public function test_varian_yang_sudah_dipakai_hilang_dari_opsi_baris_lain(): void
    {
        $this->actingAs(User::factory()->create());
        $brand = Brand::create(['nama_brand' => 'Kremlin']);
        $artikel = Artikel::create(['brand_id' => $brand->id, 'nama_artikel' => 'Blasted', 'upah_jahit_per_pcs' => 10000, 'harga_jual_per_pcs' => 150000, 'berlaku_mulai' => now()->toDateString()]);
        $warna = Warna::create(['nama_warna' => 'Hitam']);
        $ukL = Ukuran::create(['nama_ukuran' => 'L']);
        $ukXL = Ukuran::create(['nama_ukuran' => 'XL']);
        $varL = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukL->id]);
        $varXL = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukXL->id]);

        $component = Livewire::test(\App\Filament\Resources\Pengirimen\Pages\CreatePengiriman::class)
            ->fillForm([
                'brand_id' => $brand->id,
                'tanggal_kirim' => now()->toDateString(),
                'details' => [
                    ['artikel_id_filter' => $artikel->id, 'warna_filter_id' => $warna->id, 'artikel_variant_id' => $varL->id, 'jumlah_dikirim' => '5'],
                    ['artikel_id_filter' => $artikel->id, 'warna_filter_id' => $warna->id, 'artikel_variant_id' => null, 'jumlah_dikirim' => null],
                ],
            ]);

        // Baris ke-2: varian L sudah dipakai baris ke-1 -> tidak muncul; XL masih ada.
        $repeater = $component->instance()->form->getComponent(fn ($c) => $c instanceof \Filament\Forms\Components\Repeater && $c->getName() === 'details');
        $items = array_values($repeater->getChildSchemas());
        $select = collect($items[1]->getComponents())->first(fn ($c) => $c instanceof \Filament\Forms\Components\Select && $c->getName() === 'artikel_variant_id');
        $opsi = array_keys($select->getOptions());

        $this->assertNotContains($varL->id, $opsi);
        $this->assertContains($varXL->id, $opsi);
    }

    public function test_dua_varian_berbeda_tetap_bisa(): void
    {
        $this->actingAs(User::factory()->create());
        $brand = Brand::create(['nama_brand' => 'Kremlin']);
        $artikel = Artikel::create(['brand_id' => $brand->id, 'nama_artikel' => 'Blasted', 'upah_jahit_per_pcs' => 10000, 'harga_jual_per_pcs' => 150000, 'berlaku_mulai' => now()->toDateString()]);
        $warna = Warna::create(['nama_warna' => 'Hitam']);
        $ukL = Ukuran::create(['nama_ukuran' => 'L']);
        $ukXL = Ukuran::create(['nama_ukuran' => 'XL']);
        $varL = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukL->id]);
        $varXL = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukXL->id]);

        Livewire::test(\App\Filament\Resources\Pengirimen\Pages\CreatePengiriman::class)
            ->fillForm([
                'brand_id' => $brand->id,
                'tanggal_kirim' => now()->toDateString(),
                'details' => [
                    ['artikel_id_filter' => $artikel->id, 'warna_filter_id' => $warna->id, 'artikel_variant_id' => $varL->id, 'jumlah_dikirim' => '5'],
                    ['artikel_id_filter' => $artikel->id, 'warna_filter_id' => $warna->id, 'artikel_variant_id' => $varXL->id, 'jumlah_dikirim' => '3'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseCount('pengiriman_details', 2);
    }
}
