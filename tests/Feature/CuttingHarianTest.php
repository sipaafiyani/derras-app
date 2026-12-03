<?php

namespace Tests\Feature;

use App\Filament\Resources\CuttingHarians\Pages\CreateCuttingHarian;
use App\Filament\Resources\CuttingHarians\Pages\EditCuttingHarian;
use App\Filament\Resources\CuttingHarians\Pages\ListCuttingHarians;
use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Bahan;
use App\Models\Brand;
use App\Models\CuttingHarian;
use App\Models\Pegawai;
use App\Models\Pesanan;
use App\Models\PesananBahan;
use App\Models\PesananDetail;
use App\Models\Ukuran;
use App\Models\User;
use App\Models\Warna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regression test modul Cutting & Sablon (Tahap 2) -- menutupi alur utuh: PO (Pesanan)
 * dengan resep roll -> Cutting Harian (pilih PO, repeater bahan & hasil potongan otomatis
 * terisi) -> pengurangan stok Bahan kain + snapshot cutting_harian_details.
 */
class CuttingHarianTest extends TestCase
{
    use RefreshDatabase;

    private function seedPesananSiapCutting(): Pesanan
    {
        $brand = Brand::create(['nama_brand' => 'Matahari Grup']);
        $artikel = Artikel::create([
            'brand_id' => $brand->id,
            'nama_artikel' => 'Jaket Varsity B',
            'upah_jahit_per_pcs' => 5000,
            'upah_cutting_per_pcs' => 650,
            'harga_jual_per_pcs' => 75000,
            'berlaku_mulai' => now()->toDateString(),
        ]);
        $warna = Warna::create(['nama_warna' => 'Hitam-Abu']);
        $ukuranS = Ukuran::create(['nama_ukuran' => 'S']);
        $ukuranM = Ukuran::create(['nama_ukuran' => 'M']);

        $variantS = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukuranS->id]);
        $variantM = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukuranM->id]);

        $bahanHitam = Bahan::create(['nama_bahan' => 'Katun Combed 30s - Hitam', 'satuan' => 'roll']);
        $bahanAbu = Bahan::create(['nama_bahan' => 'Katun Combed 30s - Abu', 'satuan' => 'roll']);

        $pesanan = Pesanan::create([
            'brand_id' => $brand->id,
            'nomor_po_brand' => 'MG/X/0914',
            'tanggal_pesan' => now()->toDateString(),
            'artikel_id' => $artikel->id,
            'warna_id' => $warna->id,
            'jumlah_roll' => 20,
        ]);

        PesananBahan::create(['pesanan_id' => $pesanan->id, 'bahan_id' => $bahanHitam->id, 'jumlah_roll' => 12]);
        PesananBahan::create(['pesanan_id' => $pesanan->id, 'bahan_id' => $bahanAbu->id, 'jumlah_roll' => 8]);

        PesananDetail::create(['pesanan_id' => $pesanan->id, 'artikel_variant_id' => $variantS->id, 'jumlah_dipesan' => 200]);
        PesananDetail::create(['pesanan_id' => $pesanan->id, 'artikel_variant_id' => $variantM->id, 'jumlah_dipesan' => 200]);

        return $pesanan;
    }

    public function test_memilih_pesanan_mengisi_repeater_bahan_dan_hasil_potongan_otomatis(): void
    {
        $this->actingAs(User::factory()->create());
        $pesanan = $this->seedPesananSiapCutting();
        Pegawai::create(['nama' => 'Darto', 'status' => 'aktif', 'role_kerja' => 'cutting']);

        $livewire = Livewire::test(CreateCuttingHarian::class)
            ->assertOk()
            ->set('data.pesanan_id', $pesanan->id);

        $bahanDipotong = $livewire->get('data.bahan_dipotong');
        $hasilPotongan = $livewire->get('data.hasil_potongan');

        $this->assertCount(2, $bahanDipotong);
        $this->assertCount(2, $hasilPotongan);
        $this->assertSame(12, (int) collect($bahanDipotong)->firstWhere('bahan_id', $pesanan->pesananBahans()->where('jumlah_roll', 12)->first()->bahan_id)['jumlah_roll']);
    }

    public function test_simpan_cutting_harian_membuat_header_detail_dan_mengurangi_stok_bahan(): void
    {
        $this->actingAs(User::factory()->create());
        $pesanan = $this->seedPesananSiapCutting();
        $pegawai = Pegawai::create(['nama' => 'Darto', 'status' => 'aktif', 'role_kerja' => 'cutting']);

        $bahanHitamId = $pesanan->pesananBahans()->where('jumlah_roll', 12)->first()->bahan_id;
        $bahanAbuId = $pesanan->pesananBahans()->where('jumlah_roll', 8)->first()->bahan_id;
        $variantS = $pesanan->details()->first()->artikel_variant_id;
        $variantM = $pesanan->details()->skip(1)->first()->artikel_variant_id;

        Livewire::test(CreateCuttingHarian::class)
            ->set('data.pesanan_id', $pesanan->id)
            ->set('data.pegawai_id', $pegawai->id)
            ->set('data.tanggal', now()->toDateString())
            ->set('data.bahan_dipotong', [
                ['bahan_id' => $bahanHitamId, 'jumlah_roll' => 12],
                ['bahan_id' => $bahanAbuId, 'jumlah_roll' => 8],
            ])
            ->set('data.hasil_potongan', [
                ['artikel_variant_id' => $variantS, 'dipesan' => 200, 'jumlah_pcs' => 200],
                ['artikel_variant_id' => $variantM, 'dipesan' => 200, 'jumlah_pcs' => 195],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $cuttingHarian = CuttingHarian::where('pesanan_id', $pesanan->id)->first();
        $this->assertNotNull($cuttingHarian);
        $this->assertSame(2, $cuttingHarian->bahans()->count());
        $this->assertSame(2, $cuttingHarian->details()->count());

        // Total pcs 395 (200 + 195) x upah_cutting_per_pcs 650 = 256.750.
        $this->assertSame(650.0, (float) $cuttingHarian->upah_per_pcs_saat_itu);
        $this->assertSame(256750.0, (float) $cuttingHarian->subtotal);

        // Bahan kain berkurang sesuai realisasi roll (bukan alokasi rencana).
        $bahanHitam = Bahan::find($bahanHitamId)->fresh();
        $bahanAbu = Bahan::find($bahanAbuId)->fresh();
        $this->assertSame(-12.0, $bahanHitam->sisa_stok);
        $this->assertSame(-8.0, $bahanAbu->sisa_stok);
    }

    public function test_pesanan_yang_sudah_dipotong_tidak_muncul_lagi_di_pilihan(): void
    {
        $this->actingAs(User::factory()->create());
        $pesanan = $this->seedPesananSiapCutting();
        $pegawai = Pegawai::create(['nama' => 'Darto', 'status' => 'aktif', 'role_kerja' => 'cutting']);

        CuttingHarian::create([
            'pegawai_id' => $pegawai->id,
            'pesanan_id' => $pesanan->id,
            'tanggal' => now()->toDateString(),
            'upah_per_pcs_saat_itu' => 650,
            'subtotal' => 0,
        ]);

        $livewire = Livewire::test(CreateCuttingHarian::class)->assertOk();

        $pesananField = collect($livewire->instance()->form->getFlatComponents())
            ->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'pesanan_id');

        $this->assertArrayNotHasKey($pesanan->id, $pesananField->getOptions());
    }

    public function test_list_dan_edit_cutting_harian_render(): void
    {
        $this->actingAs(User::factory()->create());
        $pesanan = $this->seedPesananSiapCutting();
        $pegawai = Pegawai::create(['nama' => 'Darto', 'status' => 'aktif', 'role_kerja' => 'cutting']);

        $cuttingHarian = CuttingHarian::create([
            'pegawai_id' => $pegawai->id,
            'pesanan_id' => $pesanan->id,
            'tanggal' => now()->toDateString(),
            'upah_per_pcs_saat_itu' => 650,
            'subtotal' => 256750,
        ]);

        Livewire::test(ListCuttingHarians::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$cuttingHarian]);

        Livewire::test(EditCuttingHarian::class, ['record' => $cuttingHarian->getRouteKey()])
            ->assertOk()
            ->assertFormSet(['pegawai_id' => $pegawai->id]);
    }
}
