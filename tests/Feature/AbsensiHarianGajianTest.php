<?php

namespace Tests\Feature;

use App\Models\AbsensiHarian;
use App\Models\CatatanGajianHarian;
use App\Models\KasbonTransaksi;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class AbsensiHarianGajianTest extends TestCase
{
    use RefreshDatabase;

    private function buatPegawaiHarian(string $nama, float $gajiMingguan): Pegawai
    {
        return Pegawai::create([
            'nama' => $nama,
            'status' => 'aktif',
            'tipe' => 'harian',
            'gaji_mingguan' => $gajiMingguan,
        ]);
    }

    private function tandaiHadir(Pegawai $pegawai, Carbon $tanggal): void
    {
        AbsensiHarian::create([
            'pegawai_id' => $pegawai->id,
            'tanggal' => $tanggal->toDateString(),
        ]);
    }

    /**
     * Sunday acuan minggu uji -- diturunkan dari startOfWeek(SUNDAY), bukan tanggal
     * ditebak manual, supaya tidak tergantung hari apa sebenarnya 1 Okt 2026 jatuhnya.
     */
    private function mingguAcuan(): Carbon
    {
        return Carbon::parse('2026-10-01')->startOfWeek(Carbon::SUNDAY);
    }

    public function test_gaji_kotor_berbagai_jumlah_hari_hadir(): void
    {
        $pegawai = $this->buatPegawaiHarian('Budi', 1_000_000);
        $mulai = $this->mingguAcuan();
        $selesai = $mulai->copy()->addDays(6);

        // 0 hari hadir -> gaji kotor 0.
        $hasil = CatatanGajianHarian::hitungUntuk($pegawai, $mulai, $selesai);
        $this->assertSame(0, $hasil['hari_hadir']);
        $this->assertEqualsWithDelta(0.0, $hasil['gaji_kotor'], 0.01);

        // 3 hari hadir -> 1.000.000 * 3/6 = 500.000.
        $this->tandaiHadir($pegawai, $mulai);
        $this->tandaiHadir($pegawai, $mulai->copy()->addDay());
        $this->tandaiHadir($pegawai, $mulai->copy()->addDays(2));
        $hasil = CatatanGajianHarian::hitungUntuk($pegawai, $mulai, $selesai);
        $this->assertSame(3, $hasil['hari_hadir']);
        $this->assertEqualsWithDelta(500_000.0, $hasil['gaji_kotor'], 0.01);

        // 5 hari hadir -> round(1.000.000 * 5/6) = 833.333.
        $this->tandaiHadir($pegawai, $mulai->copy()->addDays(3));
        $this->tandaiHadir($pegawai, $mulai->copy()->addDays(4));
        $hasil = CatatanGajianHarian::hitungUntuk($pegawai, $mulai, $selesai);
        $this->assertSame(5, $hasil['hari_hadir']);
        $this->assertEqualsWithDelta(833_333.0, $hasil['gaji_kotor'], 0.01);

        // 6 hari hadir -> gaji mingguan penuh, pas 1.000.000.
        $this->tandaiHadir($pegawai, $mulai->copy()->addDays(5));
        $hasil = CatatanGajianHarian::hitungUntuk($pegawai, $mulai, $selesai);
        $this->assertSame(6, $hasil['hari_hadir']);
        $this->assertEqualsWithDelta(1_000_000.0, $hasil['gaji_kotor'], 0.01);
    }

    public function test_hadir_7_hari_dibatasi_maksimal_gaji_mingguan(): void
    {
        $pegawai = $this->buatPegawaiHarian('Citra', 800_000);
        $mulai = $this->mingguAcuan();
        $selesai = $mulai->copy()->addDays(6);

        foreach (range(0, 6) as $i) {
            $this->tandaiHadir($pegawai, $mulai->copy()->addDays($i));
        }

        $hasil = CatatanGajianHarian::hitungUntuk($pegawai, $mulai, $selesai);

        $this->assertSame(7, $hasil['hari_hadir']);
        // BUKAN 800.000 * 7/6 = 933.333 -- dibatasi maksimal gaji_mingguan.
        $this->assertEqualsWithDelta(800_000.0, $hasil['gaji_kotor'], 0.01);
    }

    public function test_dua_pegawai_independen_di_minggu_yang_sama(): void
    {
        $mulai = $this->mingguAcuan();
        $selesai = $mulai->copy()->addDays(6);

        $a = $this->buatPegawaiHarian('Pegawai A', 1_000_000);
        $b = $this->buatPegawaiHarian('Pegawai B', 800_000);

        foreach (range(0, 4) as $i) {
            $this->tandaiHadir($a, $mulai->copy()->addDays($i));
        }
        foreach (range(0, 2) as $i) {
            $this->tandaiHadir($b, $mulai->copy()->addDays($i));
        }

        $hasilA = CatatanGajianHarian::hitungUntuk($a, $mulai, $selesai);
        $hasilB = CatatanGajianHarian::hitungUntuk($b, $mulai, $selesai);

        $this->assertSame(5, $hasilA['hari_hadir']);
        $this->assertEqualsWithDelta(833_333.0, $hasilA['gaji_kotor'], 0.01);

        $this->assertSame(3, $hasilB['hari_hadir']);
        $this->assertEqualsWithDelta(400_000.0, $hasilB['gaji_kotor'], 0.01);
    }

    public function test_tanpa_kasbon_gaji_bersih_sama_dengan_gaji_kotor(): void
    {
        $pegawai = $this->buatPegawaiHarian('Dedi', 900_000);
        $mulai = $this->mingguAcuan();
        $selesai = $mulai->copy()->addDays(6);

        foreach (range(0, 3) as $i) {
            $this->tandaiHadir($pegawai, $mulai->copy()->addDays($i));
        }

        $hasil = CatatanGajianHarian::hitungUntuk($pegawai, $mulai, $selesai);

        $this->assertEqualsWithDelta(0.0, $hasil['potongan_kasbon'], 0.01);
        $this->assertEqualsWithDelta(0.0, $hasil['sisa_kasbon'], 0.01);
        $this->assertEqualsWithDelta($hasil['gaji_kotor'], $hasil['gaji_bersih'], 0.01);
    }

    public function test_potongan_kasbon_lebih_kecil_dari_gaji_kotor(): void
    {
        $pegawai = $this->buatPegawaiHarian('Eka', 1_000_000);
        $mulai = $this->mingguAcuan();
        $selesai = $mulai->copy()->addDays(6);

        foreach (range(0, 5) as $i) {
            $this->tandaiHadir($pegawai, $mulai->copy()->addDays($i));
        }

        KasbonTransaksi::create([
            'pegawai_id' => $pegawai->id,
            'tanggal' => $mulai->toDateString(),
            'jenis' => 'pinjam',
            'nominal' => 300_000,
        ]);

        $hasil = CatatanGajianHarian::hitungUntuk($pegawai, $mulai, $selesai);

        $this->assertEqualsWithDelta(1_000_000.0, $hasil['gaji_kotor'], 0.01);
        $this->assertEqualsWithDelta(300_000.0, $hasil['potongan_kasbon'], 0.01);
        $this->assertEqualsWithDelta(0.0, $hasil['sisa_kasbon'], 0.01);
        $this->assertEqualsWithDelta(700_000.0, $hasil['gaji_bersih'], 0.01);
    }

    public function test_potongan_kasbon_lebih_besar_dari_gaji_kotor_dibatasi_dan_dibawa_ke_minggu_berikutnya(): void
    {
        $pegawai = $this->buatPegawaiHarian('Fajar', 500_000);
        $mulai1 = $this->mingguAcuan();
        $selesai1 = $mulai1->copy()->addDays(6);

        foreach (range(0, 5) as $i) {
            $this->tandaiHadir($pegawai, $mulai1->copy()->addDays($i));
        }

        KasbonTransaksi::create([
            'pegawai_id' => $pegawai->id,
            'tanggal' => $mulai1->toDateString(),
            'jenis' => 'pinjam',
            'nominal' => 800_000,
        ]);

        $hasil1 = CatatanGajianHarian::hitungUntuk($pegawai, $mulai1, $selesai1);
        $this->assertEqualsWithDelta(500_000.0, $hasil1['gaji_kotor'], 0.01);
        // Potongan dibatasi maksimal gaji_kotor minggu itu, BUKAN 800.000 penuh.
        $this->assertEqualsWithDelta(500_000.0, $hasil1['potongan_kasbon'], 0.01);
        $this->assertEqualsWithDelta(300_000.0, $hasil1['sisa_kasbon'], 0.01);
        $this->assertEqualsWithDelta(0.0, $hasil1['gaji_bersih'], 0.01);

        CatatanGajianHarian::finalisasiMinggu($pegawai, $mulai1, $selesai1);

        // Minggu berikutnya -- sisa kasbon 300.000 harus terbawa (carry-over).
        $mulai2 = $mulai1->copy()->addWeek();
        $selesai2 = $mulai2->copy()->addDays(6);

        foreach (range(0, 5) as $i) {
            $this->tandaiHadir($pegawai, $mulai2->copy()->addDays($i));
        }

        $hasil2 = CatatanGajianHarian::hitungUntuk($pegawai, $mulai2, $selesai2);
        $this->assertEqualsWithDelta(500_000.0, $hasil2['gaji_kotor'], 0.01);
        $this->assertEqualsWithDelta(300_000.0, $hasil2['potongan_kasbon'], 0.01);
        $this->assertEqualsWithDelta(0.0, $hasil2['sisa_kasbon'], 0.01);
        $this->assertEqualsWithDelta(200_000.0, $hasil2['gaji_bersih'], 0.01);
    }

    public function test_minggu_final_tidak_bisa_difinalisasi_ulang(): void
    {
        $pegawai = $this->buatPegawaiHarian('Gino', 1_000_000);
        $mulai = $this->mingguAcuan();
        $selesai = $mulai->copy()->addDays(6);

        foreach (range(0, 5) as $i) {
            $this->tandaiHadir($pegawai, $mulai->copy()->addDays($i));
        }

        CatatanGajianHarian::finalisasiMinggu($pegawai, $mulai, $selesai);

        $this->expectException(RuntimeException::class);
        CatatanGajianHarian::finalisasiMinggu($pegawai, $mulai, $selesai);
    }

    public function test_absensi_minggu_final_tidak_bisa_diubah_atau_dihapus(): void
    {
        $pegawai = $this->buatPegawaiHarian('Hari', 1_000_000);
        $mulai = $this->mingguAcuan();
        $selesai = $mulai->copy()->addDays(6);

        $this->tandaiHadir($pegawai, $mulai);

        CatatanGajianHarian::finalisasiMinggu($pegawai, $mulai, $selesai);

        $absensi = AbsensiHarian::where('pegawai_id', $pegawai->id)
            ->whereDate('tanggal', $mulai->toDateString())
            ->first();

        $this->assertNotNull($absensi->catatan_gajian_harian_id);

        $gagalUpdate = false;

        try {
            $absensi->update(['catatan_gajian_harian_id' => null]);
        } catch (RuntimeException) {
            $gagalUpdate = true;
        }

        $this->assertTrue($gagalUpdate, 'Absensi minggu final seharusnya tidak bisa diupdate.');

        $gagalHapus = false;

        try {
            $absensi->delete();
        } catch (RuntimeException) {
            $gagalHapus = true;
        }

        $this->assertTrue($gagalHapus, 'Absensi minggu final seharusnya tidak bisa dihapus.');
    }

    public function test_perubahan_gaji_mingguan_setelah_final_tidak_mengubah_snapshot(): void
    {
        $pegawai = $this->buatPegawaiHarian('Indra', 1_000_000);
        $mulai = $this->mingguAcuan();
        $selesai = $mulai->copy()->addDays(6);

        foreach (range(0, 5) as $i) {
            $this->tandaiHadir($pegawai, $mulai->copy()->addDays($i));
        }

        $catatan = CatatanGajianHarian::finalisasiMinggu($pegawai, $mulai, $selesai);
        $this->assertEqualsWithDelta(1_000_000.0, $catatan->gaji_bersih, 0.01);

        $pegawai->update(['gaji_mingguan' => 2_500_000]);

        $catatan->refresh();
        $this->assertEqualsWithDelta(1_000_000.0, $catatan->gaji_mingguan, 0.01);
        $this->assertEqualsWithDelta(1_000_000.0, $catatan->gaji_bersih, 0.01);
    }

    public function test_kasbon_baru_setelah_final_tidak_mengubah_potongan_snapshot_minggu_lama(): void
    {
        $pegawai = $this->buatPegawaiHarian('Joko', 1_000_000);
        $mulai = $this->mingguAcuan();
        $selesai = $mulai->copy()->addDays(6);

        foreach (range(0, 5) as $i) {
            $this->tandaiHadir($pegawai, $mulai->copy()->addDays($i));
        }

        $catatan = CatatanGajianHarian::finalisasiMinggu($pegawai, $mulai, $selesai);
        $this->assertEqualsWithDelta(0.0, $catatan->potongan_kasbon, 0.01);
        $this->assertEqualsWithDelta(1_000_000.0, $catatan->gaji_bersih, 0.01);

        // Kasbon baru dicatat SETELAH minggu lama final.
        KasbonTransaksi::create([
            'pegawai_id' => $pegawai->id,
            'tanggal' => $selesai->copy()->addDay()->toDateString(),
            'jenis' => 'pinjam',
            'nominal' => 400_000,
        ]);

        $catatan->refresh();
        // Snapshot minggu lama TIDAK berubah.
        $this->assertEqualsWithDelta(0.0, $catatan->potongan_kasbon, 0.01);
        $this->assertEqualsWithDelta(1_000_000.0, $catatan->gaji_bersih, 0.01);
    }

    public function test_potongan_otomatis_dari_finalisasi_tidak_bisa_diubah_atau_dihapus_manual(): void
    {
        $pegawai = $this->buatPegawaiHarian('Karim', 500_000);
        $mulai = $this->mingguAcuan();
        $selesai = $mulai->copy()->addDays(6);

        foreach (range(0, 5) as $i) {
            $this->tandaiHadir($pegawai, $mulai->copy()->addDays($i));
        }

        KasbonTransaksi::create([
            'pegawai_id' => $pegawai->id,
            'tanggal' => $mulai->toDateString(),
            'jenis' => 'pinjam',
            'nominal' => 500_000,
        ]);

        CatatanGajianHarian::finalisasiMinggu($pegawai, $mulai, $selesai);

        $potongan = KasbonTransaksi::where('pegawai_id', $pegawai->id)->where('jenis', 'potong')->first();
        $this->assertNotNull($potongan);
        $this->assertTrue($potongan->dihasilkan_otomatis);

        $gagalUpdate = false;

        try {
            $potongan->update(['nominal' => 1]);
        } catch (RuntimeException) {
            $gagalUpdate = true;
        }

        $this->assertTrue($gagalUpdate);

        $gagalHapus = false;

        try {
            $potongan->delete();
        } catch (RuntimeException) {
            $gagalHapus = true;
        }

        $this->assertTrue($gagalHapus);
    }

    public function test_grid_absensi_harian_terurut_kode_pegawai_natural_bukan_nama(): void
    {
        $this->actingAs(User::factory()->create());

        // Nama SENGAJA ditaruh berkebalikan dari urutan kode -- kalau grid ternyata masih
        // terurut nama (bug lama sebelum fix ini), urutan hasil akan kebalik juga.
        Pegawai::create(['nama' => 'Zeta', 'status' => 'aktif', 'tipe' => 'harian', 'kode_pegawai' => 'H-1']);
        Pegawai::create(['nama' => 'Yola', 'status' => 'aktif', 'tipe' => 'harian', 'kode_pegawai' => 'H-2']);
        // "H-10" HARUS tetap di bawah "H-2" (natural sort), bukan di antara "H-1" dan
        // "H-2" (yang terjadi kalau sort string SQL polos dipakai).
        Pegawai::create(['nama' => 'Abi', 'status' => 'aktif', 'tipe' => 'harian', 'kode_pegawai' => 'H-10']);
        // Belum punya kode -- harus jatuh ke PALING BAWAH, bukan paling atas.
        Pegawai::create(['nama' => 'Aan', 'status' => 'aktif', 'tipe' => 'harian', 'kode_pegawai' => null]);

        $page = Livewire::test(\App\Filament\Pages\AbsensiHarian::class);
        $urutanKode = $page->instance()->getPegawaiHarianAktif()->pluck('kode_pegawai')->all();

        $this->assertSame(['H-1', 'H-2', 'H-10', null], $urutanKode);
    }

    public function test_halaman_baru_ter_render(): void
    {
        $this->actingAs(User::factory()->create());
        $this->buatPegawaiHarian('Lina', 1_000_000);

        Livewire::test(\App\Filament\Pages\PengaturanGaji::class)->assertOk();
        Livewire::test(\App\Filament\Pages\AbsensiHarian::class)->assertOk();
        Livewire::test(\App\Filament\Resources\KasbonTransaksis\Pages\ListKasbonTransaksis::class)->assertOk();
        Livewire::test(\App\Filament\Resources\KasbonTransaksis\Pages\CreateKasbonTransaksi::class)->assertOk();
    }

    public function test_pengaturan_gaji_tab_memisahkan_harian_dan_borongan(): void
    {
        $this->actingAs(User::factory()->create());
        $harian = $this->buatPegawaiHarian('Oskar', 900_000);
        $borongan = Pegawai::create(['nama' => 'Penjahit Putri', 'status' => 'aktif']); // default tipe = 'borongan'

        $page = Livewire::test(\App\Filament\Pages\PengaturanGaji::class);

        // Default tab 'harian' -- hanya pegawai harian yang tampil, borongan tidak.
        $page->assertCanSeeTableRecords([$harian])
            ->assertCanNotSeeTableRecords([$borongan]);

        $page->call('pilihTab', 'borongan');

        // Setelah pindah tab -- kebalikannya: cuma borongan yang tampil.
        $page->assertCanSeeTableRecords([$borongan])
            ->assertCanNotSeeTableRecords([$harian]);
    }

    public function test_tambah_pegawai_harian_lewat_action_selalu_tipe_harian(): void
    {
        $this->actingAs(User::factory()->create());

        $page = Livewire::test(\App\Filament\Pages\PengaturanGaji::class);

        $page->callAction('tambahPegawaiHarian', [
            'nama' => 'Pegawai Baru',
            'status' => 'aktif',
            'gaji_mingguan' => '750000',
        ])->assertHasNoActionErrors();

        $pegawai = Pegawai::where('nama', 'Pegawai Baru')->first();
        $this->assertNotNull($pegawai);
        $this->assertSame('harian', $pegawai->tipe);
        $this->assertEqualsWithDelta(750_000.0, (float) $pegawai->gaji_mingguan, 0.01);

        // Pegawai baru itu langsung tampil di tab 'harian' yang sedang aktif.
        $page->assertCanSeeTableRecords([$pegawai]);
    }

    public function test_action_tambah_pegawai_harian_tidak_tampil_di_tab_borongan(): void
    {
        $this->actingAs(User::factory()->create());

        $page = Livewire::test(\App\Filament\Pages\PengaturanGaji::class);
        $page->call('pilihTab', 'borongan');

        $page->assertActionHidden('tambahPegawaiHarian');
    }

    public function test_toggle_hadir_lewat_halaman_livewire(): void
    {
        $this->actingAs(User::factory()->create());
        $pegawai = $this->buatPegawaiHarian('Mira', 700_000);
        $tanggal = now()->startOfWeek(Carbon::SUNDAY)->toDateString();

        $page = Livewire::test(\App\Filament\Pages\AbsensiHarian::class);
        $page->set('tanggalFokus', $tanggal);

        $this->assertDatabaseMissing('absensi_harians', ['pegawai_id' => $pegawai->id, 'tanggal' => $tanggal]);

        $page->call('toggleHadir', $pegawai->id, $tanggal);
        $this->assertSame(1, AbsensiHarian::where('pegawai_id', $pegawai->id)->count());

        // Toggle lagi -> baris terhapus (checkbox murni ada/tidaknya baris).
        $page->call('toggleHadir', $pegawai->id, $tanggal);
        $this->assertSame(0, AbsensiHarian::where('pegawai_id', $pegawai->id)->count());
    }

    public function test_finalisasi_lewat_halaman_livewire_mengunci_minggu(): void
    {
        $this->actingAs(User::factory()->create());
        $pegawai = $this->buatPegawaiHarian('Nina', 600_000);
        $mulai = $this->mingguAcuan();

        foreach (range(0, 2) as $i) {
            $this->tandaiHadir($pegawai, $mulai->copy()->addDays($i));
        }

        $page = Livewire::test(\App\Filament\Pages\AbsensiHarian::class);
        $page->set('tanggalFokus', $mulai->toDateString());
        $page->call('finalisasi', $pegawai->id);

        $this->assertDatabaseHas('catatan_gajian_harians', [
            'pegawai_id' => $pegawai->id,
            'status' => 'final',
        ]);

        // Setelah final, toggle lewat halaman tidak lagi mengubah apa pun.
        $jumlahSebelum = AbsensiHarian::where('pegawai_id', $pegawai->id)->count();
        $page->call('toggleHadir', $pegawai->id, $mulai->toDateString());
        $this->assertSame($jumlahSebelum, AbsensiHarian::where('pegawai_id', $pegawai->id)->count());
    }
}
