<?php

namespace Tests\Feature;

use App\Models\Pegawai;
use App\Models\User;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regression test fitur "Kode Pegawai" -- ditambahkan supaya CreateProduksiHarian dan
 * ProduksiHarianForm (dipakai Edit) TIDAK diam-diam divergen lagi kayak yang kejadian
 * saat fitur ini pertama dibuat: CreateProduksiHarian punya form() sendiri (terpisah dari
 * ProduksiHarianForm::configure(), cuma dipakai Edit), jadi Select pegawai_id di 2 tempat
 * itu harus di-update BERBARENGAN.
 */
class KodePegawaiVerifyTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_data_pegawai_menampilkan_kolom_kode(): void
    {
        $this->actingAs(User::factory()->create());
        Pegawai::create(['nama' => 'Hendi', 'kode_pegawai' => '37', 'status' => 'aktif']);

        Livewire::test(\App\Filament\Resources\Pegawais\Pages\ListPegawais::class)
            ->assertOk()
            ->assertCanSeeTableRecords([Pegawai::first()])
            ->assertTableColumnExists('kode_pegawai');
    }

    public function test_search_kode_di_dropdown_pegawai_create_produksi_harian(): void
    {
        $this->assertSearchPegawaiDiForm(\App\Filament\Resources\ProduksiHarians\Pages\CreateProduksiHarian::class);
    }

    public function test_search_kode_di_dropdown_pegawai_edit_produksi_harian(): void
    {
        $pegawai = Pegawai::create(['nama' => 'Hendi', 'kode_pegawai' => '37', 'status' => 'aktif']);
        $variant = $this->seedVarianMinimal();
        $produksi = \App\Models\ProduksiHarian::create([
            'pegawai_id' => $pegawai->id,
            'artikel_variant_id' => $variant->id,
            'tanggal' => '2026-09-19',
            'jumlah_pcs' => 10,
        ]);

        $livewire = Livewire::test(\App\Filament\Resources\ProduksiHarians\Pages\EditProduksiHarian::class, ['record' => $produksi->getRouteKey()])
            ->assertOk();

        $select = $this->cariSelectPegawai($livewire);
        $results = $select->getSearchResultsFromRelationship('37');
        $this->assertSame(['37 - Hendi'], array_values($results));
    }

    /**
     * @param  class-string  $page
     */
    private function assertSearchPegawaiDiForm(string $page): void
    {
        $this->actingAs(User::factory()->create());
        Pegawai::create(['nama' => 'Hendi', 'kode_pegawai' => '37', 'status' => 'aktif']);
        Pegawai::create(['nama' => 'Nandi', 'kode_pegawai' => '40', 'status' => 'aktif']);
        Pegawai::create(['nama' => 'Nendi', 'status' => 'aktif']);

        $livewire = Livewire::test($page)->assertOk();
        $select = $this->cariSelectPegawai($livewire);

        // Ketik kode ("37") langsung ketemu "Hendi" -- ini masalah utama yang dipecahkan
        // fitur ini (dulu harus hafal ejaan nama persis, gampang salah untuk nama
        // pendek/mirip kayak hendi/nandi/nendi).
        $results = $select->getSearchResultsFromRelationship('37');
        $this->assertSame(['37 - Hendi'], array_values($results));

        // Pegawai yang belum punya kode tetap tampil cuma namanya (tidak error/kosong).
        $results2 = $select->getSearchResultsFromRelationship('Nendi');
        $this->assertSame(['Nendi'], array_values($results2));
    }

    private function cariSelectPegawai(mixed $livewire): Select
    {
        $select = collect($livewire->instance()->form->getFlatComponents(withHidden: true))
            ->first(fn ($c) => $c instanceof Select && $c->getName() === 'pegawai_id');

        $this->assertInstanceOf(Select::class, $select, 'Select pegawai_id tidak ditemukan di form.');

        return $select;
    }

    private function seedVarianMinimal(): \App\Models\ArtikelVariant
    {
        $brand = \App\Models\Brand::create(['nama_brand' => 'Acme']);
        $artikel = \App\Models\Artikel::create([
            'brand_id' => $brand->id,
            'nama_artikel' => 'Kaos',
            'upah_jahit_per_pcs' => 5000,
            'harga_jual_per_pcs' => 75000,
            'berlaku_mulai' => now()->toDateString(),
        ]);
        $warna = \App\Models\Warna::create(['nama_warna' => 'Putih']);
        $ukuran = \App\Models\Ukuran::create(['nama_ukuran' => 'M']);

        return \App\Models\ArtikelVariant::create([
            'artikel_id' => $artikel->id,
            'warna_id' => $warna->id,
            'ukuran_id' => $ukuran->id,
        ]);
    }
}
