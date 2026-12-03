<?php

namespace App\Filament\Resources\CuttingHarians\Pages;

use App\Filament\Forms\Components\AngkaInput;
use App\Filament\Resources\CuttingHarians\CuttingHarianResource;
use App\Models\ArtikelVariant;
use App\Models\Bahan;
use App\Models\CuttingHarian;
use App\Models\CuttingHarianBahan;
use App\Models\CuttingHarianDetail;
use App\Models\Pegawai;
use App\Models\Pesanan;
use App\Support\Angka;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * Form Create SENGAJA terpisah dari CuttingHarianForm (dipakai Edit) -- pola sama persis
 * dengan CreateProduksiHarian/CreatePemakaianBahanHarian. Memilih Pesanan (PO) men-trigger
 * 2 Repeater (bahan & hasil potongan) otomatis terisi dari pesananBahans/details PO itu --
 * operator cuma perlu KOREKSI angkanya kalau beda dari rencana, bukan input dari nol.
 *
 * Kedua Repeater TIDAK di-relationship() -- baris anaknya (cutting_harian_bahans/
 * cutting_harian_details) belum punya cutting_harian_id sebelum header-nya sendiri
 * tersimpan, jadi diproses manual di handleRecordCreation() (pola sama seperti
 * CreatePemakaianBahanHarian).
 */
class CreateCuttingHarian extends CreateRecord
{
    protected static string $resource = CuttingHarianResource::class;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Cutting Harian')
                    ->columns(3)
                    ->schema([
                        Select::make('pegawai_id')
                            ->label('Pegawai')
                            ->options(fn (): array => Pegawai::query()
                                ->where('status', 'aktif')
                                ->where('role_kerja', 'cutting')
                                ->orderBy('nama')
                                ->get()
                                ->mapWithKeys(fn (Pegawai $p): array => [
                                    $p->id => filled($p->kode_pegawai) ? "{$p->kode_pegawai} - {$p->nama}" : $p->nama,
                                ])
                                ->all())
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('pesanan_id')
                            ->label('Pesanan (PO)')
                            ->options(fn (): array => Pesanan::query()
                                ->whereNotNull('artikel_id')
                                ->whereDoesntHave('cuttingHarian')
                                ->with(['brand', 'artikel', 'warna'])
                                ->get()
                                ->mapWithKeys(fn (Pesanan $p): array => [$p->id => $p->label_ringkas])
                                ->all())
                            ->searchable()
                            ->live()
                            ->required()
                            ->helperText('Cuma menampilkan PO yang sudah diisi Artikel & belum pernah dipotong.')
                            ->afterStateUpdated(function (?int $state, Set $set): void {
                                $pesanan = $state ? Pesanan::with(['pesananBahans', 'details'])->find($state) : null;

                                $set('bahan_dipotong', $pesanan
                                    ? $pesanan->pesananBahans->map(fn ($pb): array => [
                                        'bahan_id' => $pb->bahan_id,
                                        'jumlah_roll' => $pb->jumlah_roll,
                                    ])->all()
                                    : []);

                                $set('hasil_potongan', $pesanan
                                    ? $pesanan->details->map(fn ($pd): array => [
                                        'artikel_variant_id' => $pd->artikel_variant_id,
                                        'dipesan' => $pd->jumlah_dipesan,
                                        'jumlah_pcs' => $pd->jumlah_dipesan,
                                    ])->all()
                                    : []);
                            }),
                        DatePicker::make('tanggal')
                            ->default(now())
                            ->required(),
                        Textarea::make('catatan')
                            ->nullable()
                            ->columnSpanFull(),
                    ]),

                Section::make('Bahan yang Dipotong')
                    ->description('Terisi otomatis dari PO terpilih -- koreksi angkanya kalau realisasinya beda dari rencana.')
                    ->visible(fn (Get $get): bool => filled($get('pesanan_id')))
                    ->schema([
                        Repeater::make('bahan_dipotong')
                            ->hiddenLabel()
                            ->addable(false)
                            ->deletable(false)
                            ->columns(3)
                            ->columnSpanFull()
                            ->schema([
                                Hidden::make('bahan_id'),
                                Placeholder::make('bahan_nama')
                                    ->label('Bahan')
                                    ->content(fn (Get $get): string => Bahan::find($get('bahan_id'))?->nama_bahan ?? '-'),
                                AngkaInput::make('jumlah_roll')
                                    ->label('Jumlah Roll Dipakai')
                                    ->required(),
                            ]),
                    ]),

                Section::make('Hasil Potongan')
                    ->description('Isi sesuai hasil nyata di lantai cutting -- boleh beda dari "Dipesan".')
                    ->visible(fn (Get $get): bool => filled($get('pesanan_id')))
                    ->schema([
                        Repeater::make('hasil_potongan')
                            ->hiddenLabel()
                            ->addable(false)
                            ->deletable(false)
                            ->columns(3)
                            ->columnSpanFull()
                            ->schema([
                                Hidden::make('artikel_variant_id'),
                                Hidden::make('dipesan'),
                                Placeholder::make('variant_nama')
                                    ->label('Ukuran')
                                    ->content(fn (Get $get): string => ArtikelVariant::find($get('artikel_variant_id'))?->ukuran?->nama_ukuran ?? '-'),
                                Placeholder::make('dipesan_info')
                                    ->label('Dipesan')
                                    ->content(fn (Get $get): string => Angka::format($get('dipesan')) ?? '-'),
                                AngkaInput::make('jumlah_pcs')
                                    ->label('Jumlah Dipotong')
                                    ->required(),
                            ]),
                    ]),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $bahanDipotong = $data['bahan_dipotong'] ?? [];
        $hasilPotongan = $data['hasil_potongan'] ?? [];

        if (empty($bahanDipotong) || empty($hasilPotongan)) {
            Notification::make()
                ->title('PO ini belum punya data bahan/ukuran')
                ->body('Lengkapi dulu daftar bahan & item di form Pesanan sebelum mencatat Cutting Harian untuk PO ini.')
                ->danger()
                ->send();

            throw (new Halt())->rollBackDatabaseTransaction();
        }

        $pesanan = Pesanan::with('artikel')->find($data['pesanan_id']);
        $totalPcs = collect($hasilPotongan)->sum(fn (array $baris): float => (float) ($baris['jumlah_pcs'] ?? 0));
        $upahPerPcs = (float) ($pesanan?->artikel?->upah_cutting_per_pcs ?? 0);

        $cuttingHarian = CuttingHarian::create([
            'pegawai_id' => $data['pegawai_id'],
            'pesanan_id' => $data['pesanan_id'],
            'tanggal' => $data['tanggal'],
            'catatan' => $data['catatan'] ?? null,
            'upah_per_pcs_saat_itu' => $upahPerPcs,
            'subtotal' => $totalPcs * $upahPerPcs,
        ]);

        foreach ($bahanDipotong as $baris) {
            CuttingHarianBahan::create([
                'cutting_harian_id' => $cuttingHarian->id,
                'bahan_id' => $baris['bahan_id'],
                'jumlah_roll' => $baris['jumlah_roll'],
            ]);
        }

        foreach ($hasilPotongan as $baris) {
            CuttingHarianDetail::create([
                'cutting_harian_id' => $cuttingHarian->id,
                'artikel_variant_id' => $baris['artikel_variant_id'],
                'jumlah_pcs' => $baris['jumlah_pcs'],
            ]);
        }

        return $cuttingHarian;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
