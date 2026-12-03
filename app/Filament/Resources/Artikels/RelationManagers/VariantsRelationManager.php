<?php

namespace App\Filament\Resources\Artikels\RelationManagers;

use App\Models\Artikel;
use App\Models\ArtikelVariant;
use App\Models\Warna;
use App\Support\Angka;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Varian (warna+ukuran) tidak dibuat satu-satu lewat form biasa -- selalu 4 baris
 * sekaligus (S/M/L/XL) lewat action "Tambah Warna" (Artikel::tambahWarna()), supaya
 * ukuran yang ada selalu lengkap & konsisten untuk semua warna di artikel yang sama.
 */
class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static ?string $title = 'Varian (Warna & Ukuran)';

    public function form(Schema $schema): Schema
    {
        // Tidak ada form create/edit biasa -- warna & ukuran dikelola lewat action
        // "Tambah Warna" di headerActions(), bukan CreateAction/EditAction per baris.
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nama_lengkap')
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('warna.nama_warna')
                    ->label('Warna')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('ukuran.nama_ukuran')
                    ->label('Ukuran')
                    ->badge()
                    ->sortable(),
                TextColumn::make('sisa_stok')
                    ->label('Sisa Stok')
                    ->state(fn (ArtikelVariant $record): int => $record->sisa_stok)
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd(),
            ])
            // Join ke ukurans supaya baris dalam grup warna yang sama terurut LOGIS (S, M,
            // L, XL, XXL) lewat ukurans.urutan, bukan alfabetis/urutan insert -- select()
            // eksplisit ke artikel_variants.* wajib dipasang supaya kolom hasil join tidak
            // ambigu/salah ke-hydrate ke model ArtikelVariant (mis. kalau kedua tabel
            // sama-sama punya kolom 'id'/'created_at').
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->join('ukurans', 'ukurans.id', '=', 'artikel_variants.ukuran_id')
                ->orderBy('artikel_variants.warna_id')
                ->orderByRaw('ukurans.urutan IS NULL, ukurans.urutan ASC, ukurans.nama_ukuran ASC')
                ->select('artikel_variants.*'))
            ->filters([
                //
            ])
            ->headerActions([
                $this->tambahWarnaAction(),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->before(function (DeleteAction $action, ArtikelVariant $record) {
                        $alasan = $record->alasanTidakBisaDihapus();

                        if ($alasan !== null) {
                            Notification::make()
                                ->title('Varian tidak bisa dihapus')
                                ->body($alasan)
                                ->danger()
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            /** @var Collection<int, ArtikelVariant> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (ArtikelVariant $variant): bool => $variant->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian varian tidak bisa dihapus')
                                    ->body(
                                        'Varian berikut masih punya data terkait: '
                                        . $bermasalah->pluck('nama_lengkap')->implode(', ')
                                        . '. Batalkan pilihan varian tersebut lalu coba lagi.'
                                    )
                                    ->danger()
                                    ->send();

                                $action->halt();
                            }
                        }),
                ]),
            ]);
    }

    protected function tambahWarnaAction(): Action
    {
        return Action::make('tambahWarna')
            ->label('Tambah Warna')
            ->schema([
                // ->options() dipakai (BUKAN ->relationship()) -- Action header table seperti
                // ini tidak punya record Eloquent ter-bind untuk di-resolve, dan
                // Select::relationship() di context seperti ini crash dengan "Call to a
                // member function hasAttribute() on null" (persis kasus yang sama dengan
                // custom Page bare InteractsWithSchemas). createOptionUsing() WAJIB
                // dipasang manual sebagai gantinya karena ->options() tidak otomatis tahu
                // cara menyimpan opsi baru seperti ->relationship() lakukan.
                Select::make('warna_id')
                    ->label('Warna')
                    ->options(fn (): array => Warna::query()->orderBy('nama_warna')->pluck('nama_warna', 'id')->all())
                    ->searchable()
                    ->preload()
                    ->required()
                    // Admin bisa pilih warna yang sudah ada ATAU langsung buat warna baru
                    // dari dropdown ini tanpa pindah ke halaman Warna -- createOptionForm
                    // tidak menghilangkan opsi "pilih dari yang sudah ada", cuma menambah
                    // tombol "+" di sebelah dropdown untuk jalur pintas bikin baru.
                    ->createOptionForm([
                        TextInput::make('nama_warna')
                            ->required()
                            // Tabel WAJIB eksplisit -- di context nested createOptionForm
                            // (form di dalam Action di dalam RelationManager) Filament
                            // salah infer tabel unique dari model RelationManager ini
                            // (ArtikelVariant/artikel_variants), bukan dari Warna/warnas
                            // yang sebenarnya dituju, dan bikin query "unique" mentah
                            // menabrak kolom yang tidak ada (SQLSTATE 42S22).
                            ->unique(table: 'warnas', ignoreRecord: true),
                    ])
                    ->createOptionUsing(fn (array $data): int => Warna::create($data)->getKey())
                    ->helperText('Otomatis membuat varian untuk setiap Ukuran yang ada di master data saat ini.'),
            ])
            ->action(function (array $data): void {
                /** @var Artikel $artikel */
                $artikel = $this->getOwnerRecord();
                $warna = Warna::findOrFail($data['warna_id']);

                $variants = $artikel->tambahWarna($warna);

                Notification::make()
                    ->title("Warna \"{$warna->nama_warna}\" ditambahkan ({$variants->count()} ukuran).")
                    ->success()
                    ->send();
            });
    }
}
