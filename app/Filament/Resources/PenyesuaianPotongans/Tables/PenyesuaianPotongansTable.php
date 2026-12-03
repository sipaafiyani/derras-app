<?php

namespace App\Filament\Resources\PenyesuaianPotongans\Tables;

use App\Models\PenyesuaianPotongan;
use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PenyesuaianPotongansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal', 'desc')
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('tanggal')
                    ->date()
                    ->sortable(),
                TextColumn::make('jenis_stok')
                    ->label('Jenis Stok')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PenyesuaianPotongan::JENIS_STOK[$state] ?? $state)
                    ->color(fn (string $state): string => $state === 'hasil_sablon' ? 'success' : 'info')
                    ->sortable(),
                TextColumn::make('artikelVariant.nama_lengkap')
                    ->label('Artikel')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('artikelVariant', function (Builder $q) use ($search) {
                            $q->whereHas('artikel', fn (Builder $q2) => $q2->where('nama_artikel', 'like', "%{$search}%"))
                                ->orWhereHas('warna', fn (Builder $q2) => $q2->where('nama_warna', 'like', "%{$search}%"))
                                ->orWhereHas('ukuran', fn (Builder $q2) => $q2->where('nama_ukuran', 'like', "%{$search}%"));
                        });
                    })
                    ->sortable(),
                TextColumn::make('arah')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'masuk' ? 'Masuk (+)' : 'Keluar (−)')
                    ->color(fn (string $state): string => $state === 'masuk' ? 'success' : 'danger')
                    ->sortable(),
                TextColumn::make('jumlah_pcs')
                    ->label('Jumlah (pcs)')
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('kategori')
                    ->badge()
                    ->color(fn ($record): string => $record->dihasilkan_opname ? 'warning' : 'gray')
                    ->sortable(),
                TextColumn::make('catatan')
                    ->limit(40)
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('user.name')
                    ->label('Diinput oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('jenis_stok')
                    ->label('Jenis Stok')
                    ->options(PenyesuaianPotongan::JENIS_STOK),
                SelectFilter::make('arah')
                    ->options([
                        'masuk' => 'Stok Masuk (+)',
                        'keluar' => 'Stok Keluar (−)',
                    ]),
                SelectFilter::make('brand')
                    ->label('Brand')
                    ->relationship('artikelVariant.artikel.brand', 'nama_brand')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('sumber')
                    ->label('Sumber')
                    ->options([
                        'manual' => 'Input manual',
                        'opname' => 'Hasil stok opname',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] === 'manual',
                        fn (Builder $q) => $q->whereNull('opname_potongan_detail_id'),
                    )->when(
                        $data['value'] === 'opname',
                        fn (Builder $q) => $q->whereNotNull('opname_potongan_detail_id'),
                    )),
                Filter::make('tanggal')
                    ->schema([
                        DatePicker::make('dari_tanggal')->label('Dari Tanggal'),
                        DatePicker::make('sampai_tanggal')->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari_tanggal'] ?? null, fn (Builder $q, $d): Builder => $q->whereDate('tanggal', '>=', $d))
                            ->when($data['sampai_tanggal'] ?? null, fn (Builder $q, $d): Builder => $q->whereDate('tanggal', '<=', $d));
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
                EditAction::make()
                    ->visible(fn ($record): bool => ! $record->dihasilkan_opname),
                DeleteAction::make()
                    ->visible(fn ($record): bool => ! $record->dihasilkan_opname),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
