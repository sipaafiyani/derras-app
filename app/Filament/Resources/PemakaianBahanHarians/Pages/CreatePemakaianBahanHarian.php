<?php

namespace App\Filament\Resources\PemakaianBahanHarians\Pages;

use App\Filament\Resources\PemakaianBahanHarians\PemakaianBahanHarianResource;
use App\Models\Bahan;
use App\Models\PemakaianBahanHarian;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use App\Filament\Forms\Components\AngkaInput;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreatePemakaianBahanHarian extends CreateRecord
{
    protected static string $resource = PemakaianBahanHarianResource::class;

    /**
     * Form khusus create ini SENGAJA beda dari PemakaianBahanHarianForm (yang dipakai
     * Edit) -- di lapangan, satu kali catat pemakaian bahan biasanya untuk beberapa bahan
     * sekaligus (kain + resleting + benang, dst) buat artikel+tanggal yang sama. Jadi
     * header (artikel_id + tanggal) ditaruh sekali, lalu Repeater 'pemakaian' berisi
     * baris bahan_id + jumlah_terpakai per bahan.
     *
     * Repeater 'pemakaian' TIDAK di-relationship() -- pemakaian_bahan_harians itu sendiri
     * row-per-bahan (bukan header-detail), jadi tidak ada tabel detail terpisah untuk
     * di-bind. State Repeater ini murni array sementara di form, diproses manual di
     * handleRecordCreation() jadi banyak baris PemakaianBahanHarian sekaligus.
     */
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pemakaian')
                    ->columns(2)
                    ->schema([
                        Select::make('artikel_id')
                            ->relationship('artikel', 'nama_artikel')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required(),
                        DatePicker::make('tanggal')
                            ->default(now())
                            ->required(),
                    ]),

                Section::make('Daftar Bahan yang Dipakai')
                    ->schema([
                        Repeater::make('pemakaian')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah bahan')
                            ->minItems(1)
                            ->defaultItems(1)
                            // ->live() supaya tambah/hapus card ikut me-refresh Placeholder
                            // "Total Item Diinput" di bawah.
                            ->live()
                            ->itemLabel(fn (?int $index): string => 'Bahan #' . (($index ?? 0) + 1))
                            ->columns(3)
                            ->columnSpanFull()
                            ->schema([
                                Select::make('bahan_id')
                                    ->label('Bahan')
                                    ->options(fn (): array => Bahan::query()->orderBy('nama_bahan')->pluck('nama_bahan', 'id')->all())
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->required()
                                    // Cegah bahan yang sama dipilih dua kali di Repeater yang
                                    // sama -- kasih error yang jelas di form SEBELUM submit,
                                    // bukan menabrak unique(artikel_id, bahan_id, tanggal) di
                                    // DB sebagai error mentah.
                                    ->distinct(),
                                AngkaInput::make('jumlah_terpakai', desimalMaks: 4)
                                    ->required(),
                                Placeholder::make('sisa_stok_bahan_info')
                                    ->label('Sisa Stok')
                                    ->content(function (Get $get): string {
                                        $bahan = Bahan::find($get('bahan_id'));

                                        if (! $bahan) {
                                            return '-';
                                        }

                                        return number_format($bahan->sisa_stok, 2, ',', '.') . ' ' . $bahan->satuan;
                                    }),
                            ]),

                        Placeholder::make('jumlah_item_info')
                            ->label('Total Item Diinput')
                            ->content(fn (Get $get): string => count($get('pemakaian') ?? []) . ' bahan')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Menggantikan perilaku default (1 form = 1 record) -- di sini 1 submit membuat
     * BANYAK baris PemakaianBahanHarian sekaligus, satu per item Repeater 'pemakaian',
     * semuanya pakai artikel_id + tanggal yang sama dari header.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $baris = $data['pemakaian'] ?? [];

        if (empty($baris)) {
            Notification::make()
                ->title('Belum ada bahan yang ditambahkan')
                ->body('Tambahkan minimal satu baris bahan sebelum menyimpan.')
                ->danger()
                ->send();

            throw (new Halt())->rollBackDatabaseTransaction();
        }

        // Duplikat ANTAR baris di Repeater yang sama sudah dicegah oleh ->distinct() di
        // Select bahan_id (di atas). Yang dicek di sini adalah duplikat terhadap data yang
        // SUDAH TERSIMPAN sebelumnya (mis. submit ulang untuk artikel+tanggal yang sama) --
        // supaya gagalnya jelas dan SEBELUM baris manapun sempat tersimpan, bukan menabrak
        // unique(artikel_id, bahan_id, tanggal) di tengah loop insert sebagai error SQL mentah.
        $bahanIdList = collect($baris)->pluck('bahan_id')->all();

        $sudahAda = PemakaianBahanHarian::query()
            ->where('artikel_id', $data['artikel_id'])
            ->where('tanggal', $data['tanggal'])
            ->whereIn('bahan_id', $bahanIdList)
            ->with('bahan')
            ->get();

        if ($sudahAda->isNotEmpty()) {
            Notification::make()
                ->title('Sebagian bahan sudah pernah dicatat')
                ->body(
                    'Bahan berikut sudah punya catatan pemakaian untuk artikel & tanggal ini: '
                    . $sudahAda->pluck('bahan.nama_bahan')->implode(', ')
                    . '. Edit catatan yang sudah ada di daftar, atau hapus baris bahan tersebut dari form ini.'
                )
                ->danger()
                ->send();

            throw (new Halt())->rollBackDatabaseTransaction();
        }

        $recordPertama = null;

        foreach ($baris as $item) {
            $record = PemakaianBahanHarian::create([
                'artikel_id' => $data['artikel_id'],
                'tanggal' => $data['tanggal'],
                'bahan_id' => $item['bahan_id'],
                'jumlah_pakai' => $item['jumlah_terpakai'],
            ]);

            $recordPertama ??= $record;
        }

        return $recordPertama;
    }

    // Default Filament mengarahkan ke halaman edit record yang baru dibuat setelah create.
    // Di sini diarahkan balik ke index supaya alur "simpan -> kembali ke daftar" lebih sesuai
    // kebiasaan pengguna dan konsisten dengan resource lain -- terlebih di sini "record yang
    // baru dibuat" cuma baris PERTAMA dari beberapa baris yang sebenarnya tersimpan, jadi
    // redirect ke edit satu baris itu saja akan membingungkan.
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
