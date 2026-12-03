<?php

namespace App\Filament\Resources\ProduksiHarians\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Support\Angka;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ProduksiHariansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('tanggal')
                    ->date()
                    ->sortable(),
                TextColumn::make('pegawai.nama')
                    ->label('Pegawai')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('artikelVariant.nama_lengkap')
                    ->label('Artikel')
                    // nama_lengkap gabungan dari 3 kolom lewat 2 level relasi (artikelVariant
                    // -> artikel/warna/ukuran) -- whereRelation() bawaan Filament cuma
                    // menembus SATU level relasi, jadi searchable(['warna','ukuran']) (nama
                    // kolom relasi warna/ukuran di artikel_variants versi lama) tidak bisa
                    // dipakai lagi setelah warna/ukuran pindah jadi master data terpisah.
                    // Solusi: query pencarian custom lewat whereHas berlapis.
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('artikelVariant', function (Builder $q) use ($search) {
                            $q->whereHas('artikel', fn (Builder $q2) => $q2->where('nama_artikel', 'like', "%{$search}%"))
                                ->orWhereHas('warna', fn (Builder $q2) => $q2->where('nama_warna', 'like', "%{$search}%"))
                                ->orWhereHas('ukuran', fn (Builder $q2) => $q2->where('nama_ukuran', 'like', "%{$search}%"));
                        });
                    })
                    ->sortable(),
                TextColumn::make('jumlah_pcs')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('subtotal')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd()
                    ->sortable(),
                // Info tambahan, bukan wajib terlihat -- disembunyikan default supaya tidak
                // memenuhi tabel untuk pengguna yang tidak butuh info ini.
                TextColumn::make('targetProduksi.artikelVariant.nama_lengkap')
                    ->label('Target Produksi')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('pegawai_id')
                    ->label('Pegawai')
                    ->relationship('pegawai', 'nama')
                    ->searchable()
                    ->preload(),
                Filter::make('tanggal')
                    ->schema([
                        DatePicker::make('dari_tanggal')
                            ->label('Dari Tanggal'),
                        DatePicker::make('sampai_tanggal')
                            ->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['dari_tanggal'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('tanggal', '>=', $date),
                            )
                            ->when(
                                $data['sampai_tanggal'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('tanggal', '<=', $date),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['dari_tanggal'] ?? null) {
                            $indicators[] = 'Dari ' . Carbon::parse($data['dari_tanggal'])->translatedFormat('d M Y');
                        }

                        if ($data['sampai_tanggal'] ?? null) {
                            $indicators[] = 'Sampai ' . Carbon::parse($data['sampai_tanggal'])->translatedFormat('d M Y');
                        }

                        return $indicators;
                    }),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
