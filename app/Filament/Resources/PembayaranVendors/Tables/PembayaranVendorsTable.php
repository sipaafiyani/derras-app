<?php

namespace App\Filament\Resources\PembayaranVendors\Tables;

use App\Models\PembayaranVendor;
use App\Models\Subkontraktor;
use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PembayaranVendorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('tanggal_bayar')
                    ->date()
                    ->sortable(),
                TextColumn::make('invoiceVendor.nomor')
                    ->label('Invoice')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('invoiceVendor.subkontraktor.nama_konveksi')
                    ->label('Vendor')
                    ->searchable(),
                TextColumn::make('mode')
                    ->label('Mode')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'nominal' => 'Nominal',
                        default => 'Per Item',
                    })
                    ->color(fn (string $state): string => $state === 'nominal' ? 'info' : 'gray'),
                TextColumn::make('total_qty')
                    ->label('Total Qty Dibayar')
                    ->state(fn (PembayaranVendor $record): int => $record->total_qty)
                    ->formatStateUsing(fn ($state): ?string => Angka::format($state))
                    ->alignEnd(),
                TextColumn::make('total_nominal')
                    ->label('Total Nominal')
                    ->state(fn (PembayaranVendor $record): float => $record->total_nominal)
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd(),
                TextColumn::make('metode_bayar')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'transfer' => 'Transfer',
                        'cash' => 'Cash',
                        default => 'Lainnya',
                    }),
            ])
            ->defaultSort('tanggal_bayar', 'desc')
            ->filters([
                SelectFilter::make('invoice_vendor_id')
                    ->label('Invoice')
                    ->relationship('invoiceVendor', 'nomor')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('vendor')
                    ->label('Vendor')
                    ->options(fn (): array => Subkontraktor::query()->orderBy('nama_konveksi')->pluck('nama_konveksi', 'id')->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! $value) {
                            return $query;
                        }

                        return $query->whereHas('invoiceVendor', fn (Builder $q) => $q->where('subkontraktor_id', $value));
                    }),
                SelectFilter::make('metode_bayar')
                    ->options([
                        'transfer' => 'Transfer',
                        'cash' => 'Cash',
                        'lainnya' => 'Lainnya',
                    ]),
                SelectFilter::make('mode')
                    ->label('Mode Pembayaran')
                    ->options([
                        'nominal' => 'Nominal',
                        'per_item' => 'Per Item',
                    ]),
                Filter::make('tanggal_bayar')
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
                                fn (Builder $query, $date): Builder => $query->whereDate('tanggal_bayar', '>=', $date),
                            )
                            ->when(
                                $data['sampai_tanggal'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('tanggal_bayar', '<=', $date),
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
                ViewAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
