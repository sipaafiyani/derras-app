<?php

namespace App\Filament\Pages;

use App\Filament\Forms\Components\AngkaInput;
use App\Models\Pegawai;
use App\Support\Angka;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use UnitEnum;

/**
 * "Pengaturan Gaji" -- halaman TERPISAH dari form Pegawai (Data Master) sesuai permintaan
 * eksplisit user ("pisah aja"), satu-satunya tempat menandai pegawai sebagai 'harian' dan
 * mengisi gaji_mingguan-nya. Dipisah (bukan field tambahan di PegawaiForm) supaya field
 * ini tidak bercampur dengan identitas dasar pegawai yang dipakai SEMUA pegawai (borongan
 * maupun harian), dan supaya admin yang mengelola gaji harian punya 1 layar ringkas berisi
 * SELURUH pegawai sekaligus (tidak perlu buka form satu-satu).
 *
 * Pola HasTable+InteractsWithTable dengan kolom INLINE-EDITABLE (SelectColumn/
 * TextInputColumn) mengikuti StokOpnameDetail/DetailsRelationManager (lihat dokblok
 * lengkap di sana) -- klik sel, ubah, langsung tersimpan tanpa form/modal terpisah.
 *
 * gaji_mingguan SENGAJA tetap bisa diedit untuk SEMUA pegawai (tidak di-->disabled() saat
 * tipe != 'harian') -- nilainya murni tidak dibaca/dipakai sama sekali oleh
 * CatatanGajianHarian::hitungUntuk() kalau tipe pegawai bukan 'harian' (lihat
 * AbsensiHarian::getPegawaiHarianAktif(), hanya pegawai tipe='harian' yang masuk alur itu),
 * jadi tidak ada resiko disalahgunakan -- mengizinkan mengisi dulu sebelum mengubah tipe
 * juga lebih nyaman dipakai (urutan pengisian bebas). Lihat
 * \App\Filament\Pages\AbsensiHarian::getPegawaiHarianAktif() -- filter tipe='harian' DAN
 * status='aktif' yang menentukan siapa saja yang tampil di grid Absensi Harian.
 *
 * Dipisah lewat TAB "Pegawai Harian" / "Penjahit (Borongan)" (public $tipeAktif + tombol
 * <x-filament::tabs.item> di blade, BUKAN SelectFilter) -- permintaan eksplisit user
 * setelah melihat tabel awal tercampur (46+ penjahit borongan menutupi segelintir pegawai
 * harian yang sebenarnya jadi fokus halaman ini). Kolom Gaji Mingguan/Saldo Kasbon juga
 * disembunyikan di tab Borongan (->visible()) -- kedua kolom itu memang tidak relevan sama
 * sekali untuk pegawai borongan.
 *
 * Header action "Tambah Pegawai Harian" (lihat getHeaderActions()) SENGAJA cuma menambah
 * pegawai BARU bertipe 'harian' -- field `tipe` tidak ditawarkan di form sama sekali
 * (dipaksa 'harian' di action()), sesuai permintaan eksplisit user ("pegawai borongan
 * gausah dimasukin"). Pegawai borongan BARU tetap dibuat lewat halaman Pegawai (Data
 * Master) seperti biasa -- halaman ini TIDAK menduplikasi jalur itu. Pegawai yang SUDAH
 * ada & ingin dipindah jadi harian tetap pakai dropdown Tipe Pegawai di tabel (bukan lewat
 * action ini), action ini murni untuk pegawai BARU yang belum tercatat sama sekali.
 */
class PengaturanGaji extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.pengaturan-gaji';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Pengaturan Gaji';

    protected static string|UnitEnum|null $navigationGroup = 'Pegawai Harian';

    protected static ?string $title = 'Pengaturan Gaji';

    /**
     * Default 'harian' -- itulah fokus utama halaman ini (lihat dokblok kelas).
     */
    public string $tipeAktif = 'harian';

    public function pilihTab(string $tipe): void
    {
        $this->tipeAktif = $tipe;
        $this->resetTable();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tambahPegawaiHarian')
                ->label('Tambah Pegawai Harian')
                ->icon(Heroicon::OutlinedPlus)
                // Cuma tampil di tab 'harian' -- menghindari kebingungan "kenapa nambah
                // pegawai harian padahal lagi lihat tab Borongan". Tidak ada tombol
                // setara untuk pegawai borongan di halaman ini sama sekali (lihat dokblok
                // kelas) -- pegawai borongan baru tetap lewat halaman Pegawai biasa.
                ->visible(fn (): bool => $this->tipeAktif === 'harian')
                ->schema([
                    TextInput::make('kode_pegawai')
                        ->label('Kode Pegawai')
                        ->nullable()
                        ->unique('pegawais', 'kode_pegawai')
                        ->helperText('Opsional, tapi kalau diisi harus unik.'),
                    TextInput::make('nama')
                        ->required(),
                    TextInput::make('no_hp')
                        ->tel()
                        ->nullable(),
                    Select::make('status')
                        ->options([
                            'aktif' => 'Aktif',
                            'nonaktif' => 'Nonaktif',
                        ])
                        ->default('aktif')
                        ->required(),
                    AngkaInput::rupiah('gaji_mingguan')
                        ->nullable()
                        ->helperText('Boleh dikosongkan dulu, diisi belakangan di tabel.'),
                ])
                ->modalHeading('Tambah Pegawai Harian')
                ->modalSubmitActionLabel('Simpan')
                ->action(function (array $data): void {
                    Pegawai::create([
                        ...$data,
                        // Dipaksa 'harian' -- BUKAN field yang bisa dipilih di form ini,
                        // lihat dokblok kelas.
                        'tipe' => 'harian',
                    ]);

                    $this->resetTable();

                    Notification::make()
                        ->title('Pegawai harian ditambahkan')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Pegawai::query()->where('tipe', $this->tipeAktif))
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextInputColumn::make('kode_pegawai')
                    ->label('Kode')
                    ->placeholder('-')
                    ->rules(fn (?Pegawai $record): array => [
                        'nullable',
                        Rule::unique('pegawais', 'kode_pegawai')->ignore($record?->id),
                    ])
                    ->searchable()
                    ->sortable(),
                TextInputColumn::make('nama')
                    ->rules(['required', 'string'])
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'aktif' ? 'success' : 'gray'),
                SelectColumn::make('tipe')
                    ->label('Tipe Pegawai')
                    ->options([
                        'borongan' => 'Borongan',
                        'harian' => 'Harian',
                    ])
                    ->sortable(),
                // Pola sama persis dengan App\Filament\Forms\Components\AngkaInput: pemisah
                // ribuan titik HANYA di tampilan (mask $money + getStateUsing memformat lewat
                // Angka::format()), nilai mentah tanpa titik yang disimpan ke DB
                // (updateStateUsing mem-parse lewat Angka::parse() sebelum save()). TIDAK
                // pakai ->type('number') -- percuma, mask memaksa type='text' (lihat
                // TextInputColumn::toEmbeddedHtml()), dan validasi "harus angka" tetap lewat
                // closure custom (BUKAN rule 'numeric' bawaan -- "800.000" lolos 'numeric'
                // Laravel sebagai 800.0, bukan tervalidasi sebagai format ribuan ID yang benar).
                TextInputColumn::make('gaji_mingguan')
                    ->label('Gaji Mingguan (Rp)')
                    ->prefix('Rp')
                    ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
                    ->getStateUsing(fn (Pegawai $record): ?string => Angka::format($record->gaji_mingguan))
                    ->updateStateUsing(function (mixed $state, Pegawai $record): ?string {
                        $parsed = Angka::parse($state);
                        $record->gaji_mingguan = $parsed;
                        $record->save();

                        return Angka::format($parsed);
                    })
                    ->rules([
                        'nullable',
                        static function (string $attribute, mixed $value, Closure $fail): void {
                            if (blank($value)) {
                                return;
                            }

                            $parsed = Angka::parse($value);

                            if ($parsed === null) {
                                $fail('Isian harus berupa angka.');

                                return;
                            }

                            if ($parsed < 0) {
                                $fail('Isian tidak boleh negatif.');
                            }
                        },
                    ])
                    ->placeholder('Belum diatur')
                    ->sortable()
                    ->visible(fn (): bool => $this->tipeAktif === 'harian'),
                TextColumn::make('saldo_kasbon')
                    ->label('Saldo Kasbon')
                    ->state(fn (Pegawai $record): float => $record->saldo_kasbon)
                    ->formatStateUsing(fn (float $state): string => 'Rp ' . number_format($state, 0, ',', '.'))
                    ->color(fn (float $state): string => $state > 0 ? 'danger' : 'gray')
                    ->alignEnd()
                    ->visible(fn (): bool => $this->tipeAktif === 'harian'),
            ])
            ->defaultSort('nama')
            ->filters([
                //
            ]);
    }
}
