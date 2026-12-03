<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\InvoiceBrand;
use App\Models\Pengiriman;
use App\Models\PengirimanDetail;
use App\Models\TagihanBrandRecord;
use App\Models\Ukuran;
use App\Models\User;
use App\Models\Warna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CetakTagihanBatchPdfTest extends TestCase
{
    use RefreshDatabase;

    private function seedBatch(): TagihanBrandRecord
    {
        $brand = Brand::create(['nama_brand' => 'Kremlin']);
        $artikel = Artikel::create(['brand_id' => $brand->id, 'nama_artikel' => 'Blasted', 'upah_jahit_per_pcs' => 10000, 'harga_jual_per_pcs' => 150000, 'berlaku_mulai' => now()->toDateString()]);
        $warna = Warna::create(['nama_warna' => 'Hitam']);
        $uk = Ukuran::create(['nama_ukuran' => 'L']);
        $variant = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $uk->id]);

        $invoiceIds = [];
        foreach ([500, 300] as $n => $qty) {
            $pengiriman = Pengiriman::create(['brand_id' => $brand->id, 'tanggal_kirim' => '2026-09-0' . ($n + 1)]);
            $pd = PengirimanDetail::create(['pengiriman_id' => $pengiriman->id, 'artikel_variant_id' => $variant->id, 'jumlah_dikirim' => $qty]);
            $invoice = InvoiceBrand::create(['brand_id' => $brand->id, 'pengiriman_id' => $pengiriman->id, 'tanggal_tagihan' => $pengiriman->tanggal_kirim]);
            $invoice->detail()->create(['pengiriman_detail_id' => $pd->id, 'qty' => $qty]);
            $invoiceIds[] = $invoice->id;
        }

        $batch = TagihanBrandRecord::create([
            'brand_id' => $brand->id,
            'tanggal_buat' => '2026-09-10',
            'total_tagihan' => 0,
        ]);
        $batch->invoices()->sync($invoiceIds);
        $batch->update(['total_tagihan' => $batch->total_tagihan_invoice]);

        return $batch->fresh();
    }

    public function test_cetak_tagihan_batch_menghasilkan_pdf(): void
    {
        Storage::fake('dokumen');
        $this->actingAs(User::factory()->create());
        $batch = $this->seedBatch();

        $response = $this->get(route('tagihan-batch.cetak', $batch));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        Storage::disk('dokumen')->assertExists('tagihan-batch/batch-' . $batch->id . '-kremlin.pdf');
    }

    public function test_cetak_batch_tolak_baris_rekap_periode_lama(): void
    {
        $this->actingAs(User::factory()->create());
        $brand = Brand::create(['nama_brand' => 'Lama']);
        // Baris "rekap periode" LAMA -- tanggal_buat NULL.
        $lama = TagihanBrandRecord::create([
            'brand_id' => $brand->id,
            'tanggal_mulai' => '2026-08-01',
            'tanggal_selesai' => '2026-08-31',
            'total_tagihan' => 1000,
            'status' => 'belum_dibayar',
        ]);

        $this->get(route('tagihan-batch.cetak', $lama))->assertNotFound();
    }

    public function test_cetak_batch_butuh_login(): void
    {
        $batch = $this->seedBatch();
        $this->get(route('tagihan-batch.cetak', $batch))->assertRedirect();
    }

    public function test_cetak_batch_ringkas_menghasilkan_pdf(): void
    {
        Storage::fake('dokumen');
        $this->actingAs(User::factory()->create());
        $batch = $this->seedBatch();

        $response = $this->get(route('tagihan-batch.cetak', ['tagihanBrandRecord' => $batch, 'tipe' => 'ringkas']));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
        Storage::disk('dokumen')->assertExists('tagihan-batch/batch-' . $batch->id . '-kremlin-ringkas.pdf');
    }

    public function test_batch_pdf_tidak_menampilkan_status_bayar_atau_sisa(): void
    {
        $batch = $this->seedBatch();
        $batch->load(['brand', 'invoices.detail.artikelVariant.artikel', 'invoices.detail.artikelVariant.warna', 'invoices.detail.artikelVariant.ukuran']);

        foreach (['pdf.tagihan-batch', 'pdf.tagihan-batch-ringkas'] as $view) {
            // Hanya cek isi <body> -- <style>/logo base64 bisa kebetulan mengandung substring.
            $body = \Illuminate\Support\Str::of(view($view, ['batch' => $batch])->render())
                ->after('</style>')->__toString();
            $this->assertStringNotContainsStringIgnoringCase('belum dibayar', $body, "$view masih ada 'belum dibayar'");
            $this->assertStringNotContainsStringIgnoringCase('sisa tagihan', $body, "$view masih ada 'sisa tagihan'");
            $this->assertStringNotContainsStringIgnoringCase('sebagian dibayar', $body, "$view masih ada 'sebagian dibayar'");
            $this->assertStringNotContainsStringIgnoringCase('sudah dibayar', $body, "$view masih ada 'sudah dibayar'");
            // Total tagihan tetap ada: (500 + 300) x 150.000 = 120.000.000
            $this->assertStringContainsString('Rp 120.000.000', $body);
        }
    }

    public function test_ringkas_hanya_nomor_tanggal_nominal_tanpa_item(): void
    {
        $batch = $this->seedBatch();
        $batch->load('brand', 'invoices');

        $html = view('pdf.tagihan-batch-ringkas', ['batch' => $batch])->render();

        $this->assertStringContainsString('Nomor Invoice', $html);
        $this->assertStringContainsString('Nominal', $html);
        // Tidak ada kolom rincian item.
        $this->assertStringNotContainsString('Harga / pcs', $html);
        $this->assertStringNotContainsString('Blasted', $html);
    }
}
