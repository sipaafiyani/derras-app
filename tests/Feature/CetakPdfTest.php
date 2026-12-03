<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Models\InvoiceBrand;
use App\Models\Pengiriman;
use App\Models\PengirimanDetail;
use App\Models\Ukuran;
use App\Models\User;
use App\Models\Warna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CetakPdfTest extends TestCase
{
    use RefreshDatabase;

    private function seedPengiriman(): Pengiriman
    {
        $brand = Brand::create(['nama_brand' => 'Kremlin']);
        $artikel = Artikel::create(['brand_id' => $brand->id, 'nama_artikel' => 'Blasted', 'upah_jahit_per_pcs' => 10000, 'harga_jual_per_pcs' => 150000, 'berlaku_mulai' => now()->toDateString()]);
        $warna = Warna::create(['nama_warna' => 'Hitam']);
        $ukL = Ukuran::create(['nama_ukuran' => 'L']);
        $ukXL = Ukuran::create(['nama_ukuran' => 'XL']);
        $varL = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukL->id]);
        $varXL = ArtikelVariant::create(['artikel_id' => $artikel->id, 'warna_id' => $warna->id, 'ukuran_id' => $ukXL->id]);

        $pengiriman = Pengiriman::create(['brand_id' => $brand->id, 'tanggal_kirim' => '2026-09-15', 'catatan' => 'Titip ke ekspedisi']);
        PengirimanDetail::create(['pengiriman_id' => $pengiriman->id, 'artikel_variant_id' => $varL->id, 'jumlah_dikirim' => 1200]);
        PengirimanDetail::create(['pengiriman_id' => $pengiriman->id, 'artikel_variant_id' => $varXL->id, 'jumlah_dikirim' => 800]);

        return $pengiriman->fresh();
    }

    public function test_cetak_surat_jalan_menghasilkan_pdf(): void
    {
        Storage::fake('dokumen');
        $this->actingAs(User::factory()->create());
        $pengiriman = $this->seedPengiriman();

        $response = $this->get(route('pengiriman.surat-jalan.cetak', $pengiriman));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        Storage::disk('dokumen')->assertExists('surat-jalan/' . \Illuminate\Support\Str::slug($pengiriman->no_surat_jalan) . '.pdf');
    }

    public function test_cetak_invoice_menghasilkan_pdf(): void
    {
        Storage::fake('dokumen');
        $this->actingAs(User::factory()->create());
        $pengiriman = $this->seedPengiriman();

        $invoice = InvoiceBrand::create([
            'brand_id' => $pengiriman->brand_id,
            'pengiriman_id' => $pengiriman->id,
            'tanggal_tagihan' => '2026-09-15',
        ]);
        foreach ($pengiriman->details as $d) {
            $invoice->detail()->create(['pengiriman_detail_id' => $d->id, 'qty' => $d->jumlah_dikirim]);
        }

        $response = $this->get(route('invoice-brand.cetak', $invoice));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        Storage::disk('dokumen')->assertExists('invoice/' . \Illuminate\Support\Str::slug($invoice->nomor_tagihan) . '.pdf');
    }

    public function test_cetak_pdf_butuh_login(): void
    {
        $pengiriman = $this->seedPengiriman();
        $this->get(route('pengiriman.surat-jalan.cetak', $pengiriman))->assertRedirect();
    }

    public function test_invoice_tidak_menampilkan_status_bayar_atau_sisa(): void
    {
        $pengiriman = $this->seedPengiriman();
        $invoice = InvoiceBrand::create([
            'brand_id' => $pengiriman->brand_id,
            'pengiriman_id' => $pengiriman->id,
            'tanggal_tagihan' => '2026-09-15',
        ]);
        foreach ($pengiriman->details as $d) {
            $invoice->detail()->create(['pengiriman_detail_id' => $d->id, 'qty' => $d->jumlah_dikirim]);
        }
        $invoice->load(['brand', 'pengiriman', 'detail.artikelVariant.artikel', 'detail.artikelVariant.warna', 'detail.artikelVariant.ukuran']);

        $body = \Illuminate\Support\Str::of(view('pdf.invoice-brand', ['invoice' => $invoice])->render())
            ->after('</style>')->__toString();

        $this->assertStringNotContainsStringIgnoringCase('belum dibayar', $body);
        $this->assertStringNotContainsStringIgnoringCase('sisa tagihan', $body);
        $this->assertStringNotContainsStringIgnoringCase('sebagian dibayar', $body);
        // Total tagihan tetap ada.
        $this->assertStringContainsString('Rp 300.000.000', $body); // 2000 pcs x 150.000
    }
}
