<?php

namespace Tests\Feature;

use App\Filament\Pages\StokBahanPotongan;
use App\Filament\Resources\OpnamePotongans\Pages\EditOpnamePotongan;
use App\Filament\Resources\OpnamePotongans\Pages\ListOpnamePotongans;
use App\Filament\Resources\OpnamePotongans\RelationManagers\DetailsRelationManager;
use App\Filament\Resources\PenyesuaianPotongans\Pages\CreatePenyesuaianPotongan;
use App\Filament\Resources\PenyesuaianPotongans\Pages\EditPenyesuaianPotongan;
use App\Filament\Resources\PenyesuaianPotongans\Pages\ListPenyesuaianPotongans;
use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\CuttingHarian;
use App\Models\CuttingHarianDetail;
use App\Models\OpnamePotongan;
use App\Models\Pegawai;
use App\Models\PenyesuaianPotongan;
use App\Models\Pesanan;
use App\Models\SablonHarian;
use App\Models\Ukuran;
use App\Models\User;
use App\Models\Warna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regression test modul Cutting & Sablon (Tahap 4): formula 2 layer stok WIP (termasuk
 * penyesuaian manual), alur OpnamePotongan generate/selesaikan/batalkan, dan halaman
 * Filament baru.
 */
class StokPotonganTest extends TestCase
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

    public function test_penyesuaian_manual_mempengaruhi_layer_yang_sesuai_saja(): void
    {
        $variant = $this->seedVarianDenganHasilCutting(100);
        $this->assertSame(100, $variant->fresh()->sisa_stok_hasil_cutting);
        $this->assertSame(0, $variant->fresh()->sisa_stok_hasil_sablon);

        PenyesuaianPotongan::create([
            'artikel_variant_id' => $variant->id,
            'jenis_stok' => 'hasil_cutting',
            'tanggal' => now()->toDateString(),
            'arah' => 'keluar',
            'jumlah_pcs' => 15,
            'kategori' => 'Potongan Cacat/Reject',
        ]);
        PenyesuaianPotongan::create([
            'artikel_variant_id' => $variant->id,
            'jenis_stok' => 'hasil_sablon',
            'tanggal' => now()->toDateString(),
            'arah' => 'masuk',
            'jumlah_pcs' => 5,
            'kategori' => 'Stok Awal',
        ]);

        // Penyesuaian hasil_cutting cuma mempengaruhi layer cutting, tidak bocor ke sablon
        // (dan sebaliknya).
        $this->assertSame(85, $variant->fresh()->sisa_stok_hasil_cutting);
        $this->assertSame(5, $variant->fresh()->sisa_stok_hasil_sablon);
    }

    public function test_opname_potongan_generate_selesaikan_dan_batalkan(): void
    {
        $this->actingAs(User::factory()->create());
        $variant = $this->seedVarianDenganHasilCutting(100);

        $opname = OpnamePotongan::create(['tanggal' => now()->toDateString(), 'jenis_stok' => 'hasil_cutting']);
        $this->assertSame('draft', $opname->status);
        $this->assertStringStartsWith('OPC/', $opname->nomor);

        $ditambah = $opname->generateDetail();
        $this->assertSame(1, $ditambah);

        $detail = $opname->details()->first();
        $this->assertSame(100, $detail->stok_sistem);

        // Fisik cuma 92 -> selisih -8 -> penyesuaian keluar 8.
        $detail->update(['stok_fisik' => 92]);

        $hasil = $opname->selesaikan();
        $this->assertSame(1, $hasil['disesuaikan']);
        $this->assertSame(8, $hasil['total_keluar']);
        $this->assertSame('selesai', $opname->fresh()->status);
        $this->assertSame(92, $variant->fresh()->sisa_stok_hasil_cutting);

        $this->assertDatabaseHas('penyesuaian_potongans', [
            'artikel_variant_id' => $variant->id,
            'jenis_stok' => 'hasil_cutting',
            'opname_potongan_detail_id' => $detail->id,
            'arah' => 'keluar',
            'jumlah_pcs' => 8,
            'kategori' => PenyesuaianPotongan::KATEGORI_OPNAME,
        ]);

        $opname->batalkan();
        $this->assertSame('draft', $opname->fresh()->status);
        $this->assertSame(100, $variant->fresh()->sisa_stok_hasil_cutting);
        $this->assertDatabaseMissing('penyesuaian_potongans', ['opname_potongan_detail_id' => $detail->id]);
    }

    public function test_opname_potongan_hasil_sablon_pakai_layer_yang_benar(): void
    {
        $this->actingAs(User::factory()->create());
        $variant = $this->seedVarianDenganHasilCutting(100);
        $pegawaiSablon = Pegawai::create(['nama' => 'Wati', 'status' => 'aktif', 'role_kerja' => 'sablon']);
        SablonHarian::create([
            'pegawai_id' => $pegawaiSablon->id,
            'artikel_variant_id' => $variant->id,
            'tanggal' => now()->toDateString(),
            'jumlah_pcs' => 60,
        ]);

        $opnameCutting = OpnamePotongan::create(['tanggal' => now()->toDateString(), 'jenis_stok' => 'hasil_cutting']);
        $opnameCutting->generateDetail();
        $this->assertSame(40, $opnameCutting->details()->first()->stok_sistem);

        $opnameSablon = OpnamePotongan::create(['tanggal' => now()->toDateString(), 'jenis_stok' => 'hasil_sablon']);
        $opnameSablon->generateDetail();
        $this->assertSame(60, $opnameSablon->details()->first()->stok_sistem);
        $this->assertStringStartsWith('OPS/', $opnameSablon->nomor);
    }

    public function test_form_create_penyesuaian_potongan(): void
    {
        $this->actingAs(User::factory()->create());
        $variant = $this->seedVarianDenganHasilCutting(100);

        Livewire::test(CreatePenyesuaianPotongan::class)
            ->fillForm([
                'jenis_stok' => 'hasil_cutting',
                'tanggal' => now()->toDateString(),
                'arah' => 'keluar',
                'brand_filter_id' => $variant->artikel->brand_id,
                'artikel_id_filter' => $variant->artikel_id,
                'warna_filter_id' => $variant->warna_id,
                'artikel_variant_id' => $variant->id,
                'kategori' => 'Potongan Cacat/Reject',
                'jumlah_pcs' => 10,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(90, $variant->fresh()->sisa_stok_hasil_cutting);
    }

    public function test_halaman_baru_ter_render(): void
    {
        $this->actingAs(User::factory()->create());
        $variant = $this->seedVarianDenganHasilCutting(100);
        $opname = OpnamePotongan::create(['tanggal' => now()->toDateString(), 'jenis_stok' => 'hasil_cutting']);
        $opname->generateDetail();

        Livewire::test(StokBahanPotongan::class)->assertOk();
        Livewire::test(CreatePenyesuaianPotongan::class)->assertOk();
        Livewire::test(ListPenyesuaianPotongans::class)->assertOk();
        Livewire::test(ListOpnamePotongans::class)->assertOk();
        Livewire::test(EditOpnamePotongan::class, ['record' => $opname->getRouteKey()])->assertOk();
        Livewire::test(DetailsRelationManager::class, [
            'ownerRecord' => $opname,
            'pageClass' => EditOpnamePotongan::class,
        ])->assertOk();

        $penyesuaian = PenyesuaianPotongan::create([
            'artikel_variant_id' => $variant->id,
            'jenis_stok' => 'hasil_cutting',
            'tanggal' => now()->toDateString(),
            'arah' => 'masuk',
            'jumlah_pcs' => 5,
            'kategori' => 'Stok Awal',
        ]);
        Livewire::test(EditPenyesuaianPotongan::class, ['record' => $penyesuaian->getRouteKey()])->assertOk();
    }
}
