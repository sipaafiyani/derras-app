<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\Pegawai;
use App\Models\PenyesuaianStok;
use App\Models\Pengiriman;
use App\Models\PengirimanDetail;
use App\Models\ProduksiHarian;
use App\Models\StokOpname;
use App\Models\Ukuran;
use App\Models\User;
use App\Models\Warna;
use App\Support\KartuStok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StokPenyesuaianOpnameTest extends TestCase
{
    use RefreshDatabase;

    private function seedVarian(): ArtikelVariant
    {
        $brand = Brand::create(['nama_brand' => 'Acme']);
        $artikel = Artikel::create([
            'brand_id' => $brand->id,
            'nama_artikel' => 'Kaos Polos',
            'upah_jahit_per_pcs' => 5000,
            'harga_jual_per_pcs' => 75000,
            'berlaku_mulai' => now()->toDateString(),
        ]);
        $warna = Warna::create(['nama_warna' => 'Putih']);
        $ukuran = Ukuran::create(['nama_ukuran' => 'M']);

        return ArtikelVariant::create([
            'artikel_id' => $artikel->id,
            'warna_id' => $warna->id,
            'ukuran_id' => $ukuran->id,
        ]);
    }

    public function test_penyesuaian_manual_mempengaruhi_sisa_stok(): void
    {
        $varian = $this->seedVarian();
        $pegawai = Pegawai::create(['nama' => 'Budi', 'status' => 'aktif']);
        ProduksiHarian::create([
            'pegawai_id' => $pegawai->id,
            'artikel_variant_id' => $varian->id,
            'tanggal' => '2026-09-01',
            'jumlah_pcs' => 100,
        ]);

        $this->assertSame(100, $varian->fresh()->sisa_stok);

        PenyesuaianStok::create([
            'artikel_variant_id' => $varian->id,
            'tanggal' => '2026-09-02',
            'arah' => 'masuk',
            'jumlah_pcs' => 20,
            'kategori' => 'Retur dari Brand',
        ]);
        PenyesuaianStok::create([
            'artikel_variant_id' => $varian->id,
            'tanggal' => '2026-09-03',
            'arah' => 'keluar',
            'jumlah_pcs' => 15,
            'kategori' => 'Barang Rusak/Reject',
        ]);

        $this->assertSame(105, $varian->fresh()->sisa_stok);
    }

    public function test_stok_lama_tidak_berubah_saat_tabel_penyesuaian_kosong(): void
    {
        $varian = $this->seedVarian();
        $pegawai = Pegawai::create(['nama' => 'Budi', 'status' => 'aktif']);
        ProduksiHarian::create([
            'pegawai_id' => $pegawai->id,
            'artikel_variant_id' => $varian->id,
            'tanggal' => '2026-09-01',
            'jumlah_pcs' => 42,
        ]);

        // Rumus lama (produksi - pengiriman) vs accessor baru: harus identik.
        $rumusLama = (int) $varian->produksiHarians()->sum('jumlah_pcs')
            + (int) $varian->produksiEksternals()->sum('jumlah_pcs')
            - (int) $varian->pengirimanDetails()->sum('jumlah_dikirim');

        $this->assertSame($rumusLama, $varian->fresh()->sisa_stok);
        $this->assertSame(42, $varian->fresh()->sisa_stok);
    }

    public function test_opname_generate_selesaikan_dan_batalkan(): void
    {
        $this->actingAs(User::factory()->create());
        $varian = $this->seedVarian();
        $pegawai = Pegawai::create(['nama' => 'Budi', 'status' => 'aktif']);
        ProduksiHarian::create([
            'pegawai_id' => $pegawai->id,
            'artikel_variant_id' => $varian->id,
            'tanggal' => '2026-09-01',
            'jumlah_pcs' => 100,
        ]);

        $opname = StokOpname::create(['tanggal' => '2026-09-10']);
        $this->assertSame('draft', $opname->status);
        $this->assertStringStartsWith('OPN/', $opname->nomor);

        $ditambah = $opname->generateDetail();
        $this->assertSame(1, $ditambah);

        $detail = $opname->details()->first();
        $this->assertSame(100, $detail->stok_sistem);

        // Fisik cuma 90 -> selisih -10 -> penyesuaian keluar 10.
        $detail->update(['stok_fisik' => 90]);

        $hasil = $opname->selesaikan();
        $this->assertSame(1, $hasil['disesuaikan']);
        $this->assertSame(10, $hasil['total_keluar']);
        $this->assertSame('selesai', $opname->fresh()->status);

        $this->assertSame(90, $varian->fresh()->sisa_stok);
        $this->assertDatabaseHas('penyesuaian_stoks', [
            'artikel_variant_id' => $varian->id,
            'stok_opname_detail_id' => $detail->id,
            'arah' => 'keluar',
            'jumlah_pcs' => 10,
            'kategori' => PenyesuaianStok::KATEGORI_OPNAME,
        ]);

        // Batalkan -> stok balik 100, penyesuaian hilang, status draft.
        $opname->batalkan();
        $this->assertSame('draft', $opname->fresh()->status);
        $this->assertSame(100, $varian->fresh()->sisa_stok);
        $this->assertDatabaseMissing('penyesuaian_stoks', ['stok_opname_detail_id' => $detail->id]);
    }

    public function test_opname_melewati_baris_tanpa_stok_fisik(): void
    {
        $this->actingAs(User::factory()->create());
        $varian = $this->seedVarian();

        $opname = StokOpname::create(['tanggal' => '2026-09-10']);
        $opname->generateDetail();

        $hasil = $opname->selesaikan();

        $this->assertSame(0, $hasil['disesuaikan']);
        $this->assertNull($opname->details()->first()->selisih);
        $this->assertDatabaseCount('penyesuaian_stoks', 0);
    }

    public function test_kartu_stok_saldo_berjalan(): void
    {
        $this->actingAs(User::factory()->create());
        $varian = $this->seedVarian();
        $pegawai = Pegawai::create(['nama' => 'Budi', 'status' => 'aktif']);

        ProduksiHarian::create(['pegawai_id' => $pegawai->id, 'artikel_variant_id' => $varian->id, 'tanggal' => '2026-09-01', 'jumlah_pcs' => 100]);

        $pengiriman = Pengiriman::create(['brand_id' => $varian->artikel->brand_id, 'tanggal_kirim' => '2026-09-05']);
        PengirimanDetail::create(['pengiriman_id' => $pengiriman->id, 'artikel_variant_id' => $varian->id, 'jumlah_dikirim' => 30]);

        PenyesuaianStok::create(['artikel_variant_id' => $varian->id, 'tanggal' => '2026-09-03', 'arah' => 'masuk', 'jumlah_pcs' => 10, 'kategori' => 'Stok Awal']);

        $kartu = KartuStok::untukVarian($varian->fresh());

        $this->assertSame(0, $kartu['saldo_awal']);
        $this->assertSame(110, $kartu['total_masuk']);
        $this->assertSame(30, $kartu['total_keluar']);
        $this->assertSame(80, $kartu['saldo_akhir']);
        // 3 mutasi, saldo baris terakhir = 80.
        $this->assertCount(3, $kartu['baris']);
        $this->assertSame(80, $kartu['baris']->last()['saldo']);

        // Dengan filter dari 2026-09-04: produksi 1 Sep + penyesuaian 3 Sep jadi saldo awal (110).
        $kartuFiltered = KartuStok::untukVarian($varian->fresh(), '2026-09-04');
        $this->assertSame(110, $kartuFiltered['saldo_awal']);
        $this->assertSame(80, $kartuFiltered['saldo_akhir']);
        $this->assertCount(1, $kartuFiltered['baris']);
    }

    public function test_halaman_baru_ter_render(): void
    {
        $this->actingAs(User::factory()->create());
        $varian = $this->seedVarian();
        $opname = StokOpname::create(['tanggal' => '2026-09-10']);
        $opname->generateDetail();

        Livewire::test(\App\Filament\Pages\StokArtikel::class)->assertOk();
        Livewire::test(\App\Filament\Pages\KartuStok::class)
            ->assertOk()
            ->set('data.artikel_variant_id', $varian->id)
            ->assertOk();
        Livewire::test(\App\Filament\Resources\PenyesuaianStoks\Pages\CreatePenyesuaianStok::class)->assertOk();
        Livewire::test(\App\Filament\Resources\PenyesuaianStoks\Pages\ListPenyesuaianStoks::class)->assertOk();
        Livewire::test(\App\Filament\Resources\StokOpnames\Pages\ListStokOpnames::class)->assertOk();
        Livewire::test(\App\Filament\Resources\StokOpnames\Pages\EditStokOpname::class, ['record' => $opname->getRouteKey()])->assertOk();
        Livewire::test(\App\Filament\Resources\StokOpnames\RelationManagers\DetailsRelationManager::class, [
            'ownerRecord' => $opname,
            'pageClass' => \App\Filament\Resources\StokOpnames\Pages\EditStokOpname::class,
        ])->assertOk();
    }

    public function test_cetak_pdf_kartu_stok_dan_opname(): void
    {
        Storage::fake('dokumen');
        $this->actingAs(User::factory()->create());
        $varian = $this->seedVarian();
        $pegawai = Pegawai::create(['nama' => 'Budi', 'status' => 'aktif']);
        ProduksiHarian::create(['pegawai_id' => $pegawai->id, 'artikel_variant_id' => $varian->id, 'tanggal' => '2026-09-01', 'jumlah_pcs' => 50]);

        $r1 = $this->get(route('laporan.kartu-stok.cetak', ['artikelVariant' => $varian->id]));
        $r1->assertOk();
        $this->assertStringStartsWith('%PDF', $r1->getContent());

        $opname = StokOpname::create(['tanggal' => '2026-09-10']);
        $opname->generateDetail();

        $r2 = $this->get(route('laporan.stok-opname.cetak', $opname));
        $r2->assertOk();
        $this->assertStringStartsWith('%PDF', $r2->getContent());
    }
}
