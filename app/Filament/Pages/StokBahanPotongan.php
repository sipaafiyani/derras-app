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

/**
 * Halaman monitoring modul Cutting & Sablon, Tahap 4 -- pola sama persis dengan
 * App\Filament\Pages\StokArtikel (lihat dokblok di sana), tapi 2 kolom stok WIP
 * (Hasil Cutting & Hasil Sablon) sekaligus per varian, bukan 1 "sisa_stok".
 */
class StokBahanPotongan extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.stok-bahan-potongan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBoxArrowDown;

    protected static ?string $navigationLabel = 'Stok Bahan Potongan';

    protected static string|UnitEnum|null $navigationGroup = 'Produksi Potongan';

    protected static ?string $title = 'Stok Bahan Potongan';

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
        $brandId = $this->data['brand_id'] ?? null;

        return filled($brandId) ? (int) $brandId : null;
    }

    protected function getArtikelVariantQuery(): Builder
    {
        return ArtikelVariant::query()
            ->with(['artikel.brand', 'warna', 'ukuran'])
            ->withStokPotongan()
            ->when(
                $this->getBrandId(),
                fn (Builder $query, int $brandId): Builder => $query->whereHas(
                    'artikel',
                    fn (Builder $q) => $q->where('brand_id', $brandId),
                ),
            );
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
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('stok_hasil_cutting')
                    ->label('Hasil Cutting')
                    ->state(fn (ArtikelVariant $record): int => ArtikelVariant::hitungSisaStokHasilCuttingDari($record))
                    ->formatStateUsing(fn (int $state): string => Angka::format($state))
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state < 0 => 'danger',
                        $state === 0 => 'gray',
                        default => 'info',
                    })
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return $query->orderByRaw(
                            '(COALESCE(stok_masuk_cutting, 0) - COALESCE(stok_sablon, 0)'
                            . ' + COALESCE(stok_potongan_cutting_masuk_manual, 0) - COALESCE(stok_potongan_cutting_keluar_manual, 0)) ' . $direction
                        );
                    }),
                TextColumn::make('stok_hasil_sablon')
                    ->label('Hasil Sablon')
                    ->state(fn (ArtikelVariant $record): int => ArtikelVariant::hitungSisaStokHasilSablonDari($record))
                    ->formatStateUsing(fn (int $state): string => Angka::format($state))
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state < 0 => 'danger',
                        $state === 0 => 'gray',
                        default => 'success',
                    })
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return $query->orderByRaw(
                            '(COALESCE(stok_sablon, 0)'
                            . ' + COALESCE(stok_potongan_sablon_masuk_manual, 0) - COALESCE(stok_potongan_sablon_keluar_manual, 0)) ' . $direction
                        );
                    }),
            ])
            ->defaultSort('stok_hasil_cutting', 'desc');
    }
}
