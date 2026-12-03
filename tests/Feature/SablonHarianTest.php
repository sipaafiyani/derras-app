<?php

namespace Tests\Feature;

use App\Filament\Resources\SablonHarians\Pages\CreateSablonHarian;
use App\Filament\Resources\SablonHarians\Pages\EditSablonHarian;
use App\Filament\Resources\SablonHarians\Pages\ListSablonHarians;
use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\CuttingHarian;
use App\Models\CuttingHarianDetail;
use App\Models\Pegawai;
use App\Models\Pesanan;
use App\Models\SablonHarian;
use App\Models\Ukuran;
use App\Models\User;
use App\Models\Warna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regression test modul Cutting & Sablon (Tahap 3): SablonHarian mengurangi Stok Hasil
 * Cutting & menambah Stok Hasil Sablon, termasuk validasi tidak boleh melebihi sisa hasil
 * cutting.
 */
class SablonHarianTest extends TestCase
{
    use RefreshDatabase;

    private function seedVarianDenganHasilCutting(int $jumlahDipotong = 100): ArtikelVariant
    {
        $brand = Brand::create(['nama_brand' => 'Matahari Grup']);
        $artikel = Artikel::create([
            'brand_id' => $brand->id,
            'nama_artikel' => 'Jaket Varsity B',
            'upah_jahit_per_pcs' => 5000,
            'upah_sablon_per_pcs' => 400,
            'harga_jual_per_pcs' => 75000,
            'berlaku_mulai' => now()->toDateString(),
        ]);
        $warna = Warna::create(['nama_warna' => 'Hitam']);
        $ukuran = Ukuran::create(['nama_ukuran' => 'M']);
        $variant = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukuran->id]);

        $pesanan = Pesanan::create([
            'brand_id' => $brand->id,
            'tanggal_pesan' => now()->toDateString(),
            'artikel_id' => $artikel->id,
            'warna_id' => $warna->id,
        ]);
        $pegawaiCutting = Pegawai::create(['nama' => 'Darto', 'status' => 'aktif', 'role_kerja' => 'cutting']);
        $cuttingHarian = CuttingHarian::create([
            'pegawai_id' => $pegawaiCutting->id,
            'pesanan_id' => $pesanan->id,
            'tanggal' => now()->toDateString(),
        ]);
        CuttingHarianDetail::create([
            'cutting_harian_id' => $cuttingHarian->id,
            'artikel_variant_id' => $variant->id,
            'jumlah_pcs' => $jumlahDipotong,
        ]);

        return $variant;
    }

    public function test_sisa_stok_hasil_cutting_dan_sablon_terhitung_benar(): void
    {
        $variant = $this->seedVarianDenganHasilCutting(100);

        $this->assertSame(100, $variant->fresh()->sisa_stok_hasil_cutting);
        $this->assertSame(0, $variant->fresh()->sisa_stok_hasil_sablon);

        $pegawaiSablon = Pegawai::create(['nama' => 'Wati', 'status' => 'aktif', 'role_kerja' => 'sablon']);
        SablonHarian::create([
            'pegawai_id' => $pegawaiSablon->id,
            'artikel_variant_id' => $variant->id,
            'tanggal' => now()->toDateString(),
            'jumlah_pcs' => 60,
        ]);

        $this->assertSame(40, $variant->fresh()->sisa_stok_hasil_cutting);
        $this->assertSame(60, $variant->fresh()->sisa_stok_hasil_sablon);
    }

    public function test_upah_sablon_dihitung_otomatis_saat_create(): void
    {
        $variant = $this->seedVarianDenganHasilCutting(100);
        $pegawaiSablon = Pegawai::create(['nama' => 'Wati', 'status' => 'aktif', 'role_kerja' => 'sablon']);

        $sablon = SablonHarian::create([
            'pegawai_id' => $pegawaiSablon->id,
            'artikel_variant_id' => $variant->id,
            'tanggal' => now()->toDateString(),
            'jumlah_pcs' => 60,
        ]);

        $this->assertSame(400.0, (float) $sablon->upah_per_pcs_saat_itu);
        $this->assertSame(24000.0, (float) $sablon->subtotal);
    }

    public function test_form_create_menolak_jumlah_melebihi_sisa_hasil_cutting(): void
    {
        $this->actingAs(User::factory()->create());
        $variant = $this->seedVarianDenganHasilCutting(100);
        $pegawaiSablon = Pegawai::create(['nama' => 'Wati', 'status' => 'aktif', 'role_kerja' => 'sablon']);

        Livewire::test(CreateSablonHarian::class)
            ->fillForm([
                'pegawai_id' => $pegawaiSablon->id,
                'brand_id' => $variant->artikel->brand_id,
                'artikel_id_filter' => $variant->artikel_id,
                'warna_filter_id' => $variant->warna_id,
                'artikel_variant_id' => $variant->id,
                'tanggal' => now()->toDateString(),
                'jumlah_pcs' => 150,
            ])
            ->call('create')
            ->assertHasFormErrors(['jumlah_pcs']);

        $this->assertSame(0, SablonHarian::count());
    }

    public function test_form_create_menerima_jumlah_dalam_batas_dan_mengurangi_stok(): void
    {
        $this->actingAs(User::factory()->create());
        $variant = $this->seedVarianDenganHasilCutting(100);
        $pegawaiSablon = Pegawai::create(['nama' => 'Wati', 'status' => 'aktif', 'role_kerja' => 'sablon']);

        Livewire::test(CreateSablonHarian::class)
            ->fillForm([
                'pegawai_id' => $pegawaiSablon->id,
                'brand_id' => $variant->artikel->brand_id,
                'artikel_id_filter' => $variant->artikel_id,
                'warna_filter_id' => $variant->warna_id,
                'artikel_variant_id' => $variant->id,
                'tanggal' => now()->toDateString(),
                'jumlah_pcs' => 70,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, SablonHarian::count());
        $this->assertSame(30, $variant->fresh()->sisa_stok_hasil_cutting);
        $this->assertSame(70, $variant->fresh()->sisa_stok_hasil_sablon);
    }

    public function test_edit_boleh_menaikkan_jumlah_sampai_batas_total_hasil_cutting(): void
    {
        $this->actingAs(User::factory()->create());
        $variant = $this->seedVarianDenganHasilCutting(100);
        $pegawaiSablon = Pegawai::create(['nama' => 'Wati', 'status' => 'aktif', 'role_kerja' => 'sablon']);

        $sablon = SablonHarian::create([
            'pegawai_id' => $pegawaiSablon->id,
            'artikel_variant_id' => $variant->id,
            'tanggal' => now()->toDateString(),
            'jumlah_pcs' => 60,
        ]);

        // Menaikkan dari 60 ke 100 (pas batas total hasil cutting) harus tetap lolos --
        // kalau rumus validasi tidak memperhitungkan nilai lama record ini sendiri, baris
        // ini akan salah ditolak (dianggap sisa cuma 40, padahal menaikkan ke 100 masih sah).
        Livewire::test(EditSablonHarian::class, ['record' => $sablon->getRouteKey()])
            ->fillForm(['jumlah_pcs' => 100])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(100, $sablon->fresh()->jumlah_pcs);
        $this->assertSame(0, $variant->fresh()->sisa_stok_hasil_cutting);
    }

    public function test_list_dan_create_page_render(): void
    {
        $this->actingAs(User::factory()->create());
        $variant = $this->seedVarianDenganHasilCutting(100);
        $pegawaiSablon = Pegawai::create(['nama' => 'Wati', 'status' => 'aktif', 'role_kerja' => 'sablon']);

        $sablon = SablonHarian::create([
            'pegawai_id' => $pegawaiSablon->id,
            'artikel_variant_id' => $variant->id,
            'tanggal' => now()->toDateString(),
            'jumlah_pcs' => 10,
        ]);

        Livewire::test(ListSablonHarians::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$sablon]);

        Livewire::test(CreateSablonHarian::class)->assertOk();
    }
}
