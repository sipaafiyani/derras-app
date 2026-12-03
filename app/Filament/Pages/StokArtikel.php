<?php

namespace App\Filament\Pages;

use App\Models\ArtikelVariant;
use App\Models\Brand;
use App\Support\Angka;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StokArtikel extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.stok-artikel';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?string $navigationLabel = 'Stok Artikel';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?string $title = 'Stok Artikel';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'brand_id' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('brand_id')
                    ->label('Brand')
                    ->options(fn (): array => Brand::query()->orderBy('nama_brand')->pluck('nama_brand', 'id')->all())
                    ->searchable()
                    ->placeholder('Semua brand')
                    ->live(),
            ])
            ->statePath('data');
    }

    public function getBrandId(): ?int
    {
        // Native <select> HTML selalu mengirim value sebagai string ke Livewire, dan kalau
        // user klik tombol "X" (clear) di Select, nilainya jadi string kosong '' -- bukan
        // null -- sehingga tidak tertangkap oleh `?? null`. filled() menangani null MAUPUN
        // string kosong, baru di-cast ke int kalau memang ada isinya (lihat bug yang sama
        // di TagihanBrand::getBrandId()).
        $brandId = $this->data['brand_id'] ?? null;

        return filled($brandId) ? (int) $brandId : null;
    }

    /**
     * Satu sumber query dipakai bareng oleh table() dan getTotalSisaStok(), supaya ringkasan
     * total di atas selalu konsisten dengan isi tabel di bawahnya (termasuk filter brand).
     *
     * Subquery agregat (withSum) + rumus penggabungannya dipusatkan di
     * ArtikelVariant::scopeWithSisaStok() / hitungSisaStokDari() supaya tidak tercecer --
     * scope itu memuat 5 alias: stok_dari_pegawai, stok_dari_subkontraktor, stok_masuk_manual,
     * stok_sudah_dikirim, stok_keluar_manual (tanpa N+1).
     */
    protected function getArtikelVariantQuery(): Builder
    {
        return ArtikelVariant::query()
            ->with(['artikel.brand', 'warna', 'ukuran'])
            ->withSisaStok()
            ->when(
                $this->getBrandId(),
                fn (Builder $query, int $brandId): Builder => $query->whereHas(
                    'artikel',
                    fn (Builder $q) => $q->where('brand_id', $brandId),
                ),
            );
    }

    /**
     * Delegasi ke rumus tunggal di ArtikelVariant::hitungSisaStokDari() -- dihitung dari
     * hasil withSisaStok() yang sudah dimuat di record, bukan dengan memanggil accessor
     * sisa_stok (yang akan query ulang per baris).
     */
    protected function hitungSisaStok(ArtikelVariant $variant): int
    {
        return ArtikelVariant::hitungSisaStokDari($variant);
    }

    /**
     * Total sisa_stok dari SEMUA varian yang cocok filter (bukan cuma yang tampil di
     * halaman pagination saat ini).
     */
    public function getTotalSisaStok(): int
    {
        return $this->getArtikelVariantQuery()
            ->get()
            ->sum(fn (ArtikelVariant $variant): int => $this->hitungSisaStok($variant));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->getArtikelVariantQuery())
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('artikel.nama_artikel')
                    ->label('Nama Artikel')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('warna.nama_warna')
                    ->label('Warna')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('ukuran.nama_ukuran')
                    ->label('Ukuran')
                    ->badge()
                    ->sortable(),
                TextColumn::make('artikel.brand.nama_brand')
                    ->label('Brand')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('stok_dari_pegawai')
                    ->label('Dari Pegawai')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable()
                    ->default(0),
                TextColumn::make('stok_dari_subkontraktor')
                    ->label('Dari Subkontraktor')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable()
                    ->default(0),
                TextColumn::make('stok_masuk_manual')
                    ->label('Masuk Manual')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable()
                    ->default(0)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('stok_sudah_dikirim')
                    ->label('Sudah Dikirim')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable()
                    ->default(0),
                TextColumn::make('stok_keluar_manual')
                    ->label('Keluar Manual')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable()
                    ->default(0)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('sisa_stok')
                    ->label('Sisa Stok')
                    ->state(fn (ArtikelVariant $record): int => $this->hitungSisaStok($record))
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->badge()
                    ->color(fn (int $state): string => $state <= 0 ? 'danger' : 'success')
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return $query->orderByRaw(
                            '(COALESCE(stok_dari_pegawai, 0) + COALESCE(stok_dari_subkontraktor, 0) + COALESCE(stok_masuk_manual, 0)'
                            . ' - COALESCE(stok_sudah_dikirim, 0) - COALESCE(stok_keluar_manual, 0)) ' . $direction
                        );
                    }),
            ])
            ->defaultSort('sisa_stok', 'desc');
    }
}
