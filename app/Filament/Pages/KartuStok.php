<?php

namespace App\Filament\Pages;

use App\Models\ArtikelVariant;
use App\Support\KartuStok as KartuStokBuilder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class KartuStok extends Page
{
    protected string $view = 'filament.pages.kartu-stok';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Kartu Stok';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?string $title = 'Kartu Stok';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'artikel_variant_id' => null,
            'dari_tanggal' => null,
            'sampai_tanggal' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('artikel_variant_id')
                    ->label('Artikel / Varian')
                    ->options(fn (): array => ArtikelVariant::query()
                        ->with(['artikel', 'warna', 'ukuran'])
                        ->get()
                        ->sortBy('nama_lengkap')
                        ->mapWithKeys(fn (ArtikelVariant $v): array => [$v->id => $v->nama_lengkap])
                        ->all())
                    ->searchable()
                    ->live()
                    ->required(),
                DatePicker::make('dari_tanggal')
                    ->label('Dari Tanggal')
                    ->live(),
                DatePicker::make('sampai_tanggal')
                    ->label('Sampai Tanggal')
                    ->live(),
            ])
            ->columns(3)
            ->statePath('data');
    }

    protected function getVariantId(): ?int
    {
        $id = $this->data['artikel_variant_id'] ?? null;

        return filled($id) ? (int) $id : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getKartu(): ?array
    {
        $variantId = $this->getVariantId();

        if (! $variantId) {
            return null;
        }

        $variant = ArtikelVariant::query()->with(['artikel.brand', 'warna', 'ukuran'])->find($variantId);

        if (! $variant) {
            return null;
        }

        return KartuStokBuilder::untukVarian(
            $variant,
            $this->data['dari_tanggal'] ?? null,
            $this->data['sampai_tanggal'] ?? null,
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cetak')
                ->label('Cetak PDF')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->disabled(fn (): bool => $this->getVariantId() === null)
                ->url(fn (): ?string => $this->getVariantId() === null ? null : route('laporan.kartu-stok.cetak', [
                    'artikelVariant' => $this->getVariantId(),
                    'dari' => $this->data['dari_tanggal'] ?? null,
                    'sampai' => $this->data['sampai_tanggal'] ?? null,
                ]))
                ->openUrlInNewTab(),
        ];
    }
}
