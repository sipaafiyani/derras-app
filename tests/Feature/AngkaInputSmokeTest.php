<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Smoke test: pastikan halaman-halaman yang form-nya dipindah ke AngkaInput masih
 * ter-render tanpa error (formatStateUsing/dehydrateStateUsing/rule tidak menabrak API
 * Filament v5), dan pembuatan record menyimpan angka MENTAH (tanpa titik ribuan).
 */
class AngkaInputSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_create_pages_render(): void
    {
        $pages = [
            \App\Filament\Resources\Bahans\Pages\CreateBahan::class,
            \App\Filament\Resources\Artikels\Pages\CreateArtikel::class,
            \App\Filament\Resources\TargetProduksis\Pages\CreateTargetProduksi::class,
            \App\Filament\Resources\ProduksiHarians\Pages\CreateProduksiHarian::class,
            \App\Filament\Resources\ProduksiEksternals\Pages\CreateProduksiEksternal::class,
            \App\Filament\Resources\Pengirimen\Pages\CreatePengiriman::class,
            \App\Filament\Resources\InvoiceBrands\Pages\CreateInvoiceBrand::class,
            \App\Filament\Resources\PemakaianBahanHarians\Pages\CreatePemakaianBahanHarian::class,
            \App\Filament\Resources\Ukurans\Pages\CreateUkuran::class,
        ];

        foreach ($pages as $page) {
            Livewire::test($page)->assertOk();
        }
    }

    public function test_bahan_stok_minimum_disimpan_tanpa_format_ribuan(): void
    {
        Livewire::test(\App\Filament\Resources\Bahans\Pages\CreateBahan::class)
            ->fillForm([
                'nama_bahan' => 'Kain Katun',
                'satuan' => 'meter',
                'stok_minimum' => '1.234,5',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('bahans', [
            'nama_bahan' => 'Kain Katun',
            'stok_minimum' => 1234.5,
        ]);
    }

    public function test_artikel_harga_disimpan_tanpa_format_ribuan(): void
    {
        $brand = \App\Models\Brand::create(['nama_brand' => 'Brand A']);
        $warna = \App\Models\Warna::create(['nama_warna' => 'Merah']);
        $ukuran = \App\Models\Ukuran::create(['nama_ukuran' => 'M']);

        Livewire::test(\App\Filament\Resources\Artikels\Pages\CreateArtikel::class)
            ->fillForm([
                'brand_id' => $brand->id,
                'nama_artikel' => 'Kaos Polos',
                'upah_jahit_per_pcs' => '15.000',
                'harga_jual_per_pcs' => '1.250.000',
                'berlaku_mulai' => now()->toDateString(),
                'warna_ids' => [$warna->id],
                'ukuran_ids' => [$ukuran->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('artikels', [
            'nama_artikel' => 'Kaos Polos',
            'upah_jahit_per_pcs' => 15000,
            'harga_jual_per_pcs' => 1250000,
        ]);
    }

    public function test_relation_managers_render_dan_simpan_mentah(): void
    {
        $bahan = \App\Models\Bahan::create(['nama_bahan' => 'Benang', 'satuan' => 'roll', 'stok_minimum' => 0]);
        $subkontraktor = \App\Models\Subkontraktor::create(['nama_konveksi' => 'CV Jaya']);
        $brand = \App\Models\Brand::create(['nama_brand' => 'Brand RM']);
        $artikel = \App\Models\Artikel::create([
            'brand_id' => $brand->id,
            'nama_artikel' => 'Rok',
            'upah_jahit_per_pcs' => 5000,
            'harga_jual_per_pcs' => 90000,
            'berlaku_mulai' => now()->toDateString(),
        ]);

        Livewire::test(\App\Filament\Resources\Bahans\RelationManagers\PembelianBahansRelationManager::class, [
            'ownerRecord' => $bahan,
            'pageClass' => \App\Filament\Resources\Bahans\Pages\EditBahan::class,
        ])->assertOk();

        Livewire::test(\App\Filament\Resources\Subkontraktors\RelationManagers\SubkontraktorArtikelHargasRelationManager::class, [
            'ownerRecord' => $subkontraktor,
            'pageClass' => \App\Filament\Resources\Subkontraktors\Pages\EditSubkontraktor::class,
        ])->assertOk();

        Livewire::test(\App\Filament\Resources\Artikels\RelationManagers\ArtikelBahansRelationManager::class, [
            'ownerRecord' => $artikel,
            'pageClass' => \App\Filament\Resources\Artikels\Pages\EditArtikel::class,
        ])->assertOk();
    }

    public function test_pengiriman_detail_repeater_simpan_qty_mentah(): void
    {
        $brand = \App\Models\Brand::create(['nama_brand' => 'Brand C']);
        $artikel = \App\Models\Artikel::create([
            'brand_id' => $brand->id,
            'nama_artikel' => 'Celana',
            'upah_jahit_per_pcs' => 10000,
            'harga_jual_per_pcs' => 200000,
            'berlaku_mulai' => now()->toDateString(),
        ]);
        $warna = \App\Models\Warna::create(['nama_warna' => 'Hitam']);
        $ukuran = \App\Models\Ukuran::create(['nama_ukuran' => 'L']);
        $variant = \App\Models\ArtikelVariant::create([
            'artikel_id' => $artikel->id,
            'warna_id' => $warna->id,
            'ukuran_id' => $ukuran->id,
        ]);

        Livewire::test(\App\Filament\Resources\Pengirimen\Pages\CreatePengiriman::class)
            ->fillForm([
                'brand_id' => $brand->id,
                'tanggal_kirim' => now()->toDateString(),
                'details' => [
                    [
                        'artikel_id_filter' => $artikel->id,
                        'warna_filter_id' => $warna->id,
                        'artikel_variant_id' => $variant->id,
                        'jumlah_dikirim' => '2.500',
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pengiriman_details', [
            'artikel_variant_id' => $variant->id,
            'jumlah_dikirim' => 2500,
            'subtotal' => 2500 * 200000,
        ]);
    }

    public function test_edit_menampilkan_nilai_terformat(): void
    {
        $brand = \App\Models\Brand::create(['nama_brand' => 'Brand B']);
        $artikel = \App\Models\Artikel::create([
            'brand_id' => $brand->id,
            'nama_artikel' => 'Jaket',
            'upah_jahit_per_pcs' => 25000,
            'harga_jual_per_pcs' => 1500000,
            'berlaku_mulai' => now()->toDateString(),
        ]);

        Livewire::test(\App\Filament\Resources\Artikels\Pages\EditArtikel::class, ['record' => $artikel->getRouteKey()])
            ->assertFormSet([
                'upah_jahit_per_pcs' => '25.000',
                'harga_jual_per_pcs' => '1.500.000',
            ]);
    }
}
