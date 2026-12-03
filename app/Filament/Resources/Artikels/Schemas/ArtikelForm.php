<?php

namespace App\Filament\Resources\Artikels\Schemas;

use App\Models\Ukuran;
use App\Models\Warna;
use App\Filament\Forms\Components\AngkaInput;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ArtikelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Artikel')
                    ->columns(2)
                    ->schema([
                        Select::make('brand_id')
                            ->relationship('brand', 'nama_brand')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('nama_artikel')
                            ->required(),
                        AngkaInput::rupiah('upah_jahit_per_pcs')
                            ->required(),
                        AngkaInput::rupiah('harga_jual_per_pcs')
                            ->required(),
                        DatePicker::make('berlaku_mulai')
                            ->required(),
                    ]),

                // Cuma muncul di form Create -- di Edit, pengelolaan varian sudah dipindah
                // ke tab RelationManager "Varian (Warna & Ukuran)" (lihat
                // VariantsRelationManager), jadi 2 field ini tidak relevan lagi di sana.
                Section::make('Varian Awal (Warna & Ukuran)')
                    ->description('Pilih kombinasi warna & ukuran untuk dibuatkan variannya sekaligus begitu artikel ini disimpan.')
                    ->columns(2)
                    ->visible(fn (string $operation): bool => $operation === 'create')
                    ->schema([
                        Select::make('warna_ids')
                            ->label('Warna')
                            ->multiple()
                            ->options(fn (): array => Warna::query()->orderBy('nama_warna')->pluck('nama_warna', 'id')->all())
                            ->searchable()
                            ->preload()
                            // Opsional -- artikel "polos" (mis. bahan mentah/sample) boleh
                            // tidak punya varian warna sama sekali. Kosongkan field ini =
                            // varian dibuat dengan warna_id NULL, 1 varian per Ukuran (lihat
                            // Artikel::generateVarian()). Ukuran TETAP wajib dipilih.
                            ->placeholder('Tanpa warna (opsional)')
                            ->helperText('Kosongkan kalau artikel ini tidak punya pilihan warna.')
                            ->createOptionForm([
                                TextInput::make('nama_warna')
                                    ->required()
                                    ->unique('warnas', 'nama_warna'),
                            ])
                            ->createOptionUsing(fn (array $data): int => Warna::create($data)->id)
                            // Bukan kolom asli di tabel artikels -- diproses manual di
                            // CreateArtikel::afterCreate() lewat Artikel::generateVarian(),
                            // bukan disimpan langsung sebagai atribut Artikel.
                            ->dehydrated(false),
                        Select::make('ukuran_ids')
                            ->label('Ukuran')
                            ->multiple()
                            ->options(fn (): array => Ukuran::query()->urut()->pluck('nama_ukuran', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->required()
                            ->createOptionForm([
                                TextInput::make('nama_ukuran')
                                    ->required()
                                    ->unique('ukurans', 'nama_ukuran'),
                            ])
                            ->createOptionUsing(fn (array $data): int => Ukuran::create($data)->id)
                            ->dehydrated(false),
                    ]),
            ]);
    }
}
