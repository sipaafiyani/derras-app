<?php

namespace App\Filament\Resources\ProduksiEksternals\Tables;

use App\Filament\Resources\InvoiceVendors\InvoiceVendorResource;
use App\Models\InvoiceVendor;
use App\Models\InvoiceVendorDetail;
use App\Models\ProduksiEksternal;
use Filament\Actions\Action as NotificationAction;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Support\Angka;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProduksiEksternalsTable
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
                TextColumn::make('subkontraktor.nama_konveksi')
                    ->label('Vendor')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('artikelVariant.nama_lengkap')
                    ->label('Artikel')
                    // Lihat catatan lengkap kenapa pakai query custom (bukan
                    // searchable(['warna','ukuran'])) di ProduksiHariansTable.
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
                SelectFilter::make('subkontraktor_id')
                    ->label('Vendor')
                    ->relationship('subkontraktor', 'nama_konveksi')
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
                    // Buat 1 InvoiceVendor + N InvoiceVendorDetail sekaligus dari kiriman
                    // vendor yang dicentang -- lihat App\Models\InvoiceVendor untuk dokblok
                    // lengkap sistem paralel ini (sisi vendor dari InvoiceBrand). Dua
                    // validasi (vendor sama + belum pernah ditagih) SENGAJA dicek SEBELUM
                    // DB::transaction() dimulai -- kalau ada yang gagal, ->action() cukup
                    // return lebih awal (belum ada satu pun query tulis yang jalan), pola
                    // "validasi proaktif dulu, baru tulis" yang sama dengan
                    // CreateProduksiEksternal::handleRecordCreation().
                    BulkAction::make('buatSuratJalanInvoice')
                        ->label('Buat Surat Jalan & Invoice')
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->color('primary')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records) {
                            /** @var Collection<int, ProduksiEksternal> $records */
                            $vendorIds = $records->pluck('subkontraktor_id')->unique();

                            if ($vendorIds->count() > 1) {
                                Notification::make()
                                    ->title('Pilih kiriman dari vendor yang sama saja')
                                    ->body('Baris yang dicentang berasal dari lebih dari satu vendor sekaligus -- 1 Invoice Vendor cuma boleh menagih 1 vendor.')
                                    ->danger()
                                    ->send();

                                return;
                            }

                            $sudahDitagih = $records->filter(fn (ProduksiEksternal $r): bool => $r->sudah_ditagih);

                            if ($sudahDitagih->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian kiriman sudah pernah ditagih')
                                    ->body(
                                        'Baris berikut sudah masuk Invoice Vendor lain sebelumnya, tidak bisa ditagih dobel: '
                                        . $sudahDitagih->map(fn (ProduksiEksternal $r): string => "#{$r->id} ({$r->artikelVariant->nama_lengkap})")->implode(', ')
                                        . '. Batalkan pilihan baris tersebut lalu coba lagi.'
                                    )
                                    ->danger()
                                    ->send();

                                return;
                            }

                            if ($records->isEmpty()) {
                                return;
                            }

                            $subkontraktorId = $vendorIds->first();

                            $invoiceVendor = DB::transaction(function () use ($records, $subkontraktorId): InvoiceVendor {
                                $invoiceVendor = InvoiceVendor::create([
                                    'subkontraktor_id' => $subkontraktorId,
                                    'tanggal_tagihan' => now()->toDateString(),
                                ]);

                                foreach ($records as $record) {
                                    InvoiceVendorDetail::create([
                                        'invoice_vendor_id' => $invoiceVendor->id,
                                        'produksi_eksternal_id' => $record->id,
                                        'artikel_variant_id' => $record->artikel_variant_id,
                                        'qty' => $record->jumlah_pcs,
                                        'harga_satuan' => $record->harga_beli_per_pcs_saat_itu,
                                        'subtotal' => $record->jumlah_pcs * $record->harga_beli_per_pcs_saat_itu,
                                    ]);
                                }

                                return $invoiceVendor;
                            });

                            Notification::make()
                                ->title('Surat Jalan & Invoice berhasil dibuat')
                                ->body("Invoice {$invoiceVendor->nomor} untuk {$invoiceVendor->subkontraktor->nama_konveksi} ({$records->count()} kiriman).")
                                ->success()
                                ->actions([
                                    NotificationAction::make('lihat')
                                        ->label('Lihat Invoice')
                                        ->url(InvoiceVendorResource::getUrl('view', ['record' => $invoiceVendor]))
                                        ->openUrlInNewTab(),
                                ])
                                ->persistent()
                                ->send();
                        }),
                ]),
            ]);
    }
}
