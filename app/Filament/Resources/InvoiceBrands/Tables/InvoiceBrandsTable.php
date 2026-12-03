<?php

namespace App\Filament\Resources\InvoiceBrands\Tables;

use App\Models\InvoiceBrand;
use App\Support\Angka;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class InvoiceBrandsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // withSum() dipakai (bukan panggil accessor model per baris) supaya tidak N+1 --
            // 1 baris tabel = 1 InvoiceBrand, dan accessor total_qty_tagihan/dibayar masing-
            // masing melakukan query relasi sendiri kalau dipanggil langsung. Pola sama
            // dengan ArtikelsTable/StokArtikel.
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withSum('detail as qty_tagihan_sum', 'qty')
                ->withSum('pembayaranDetails as qty_dibayar_sum', 'qty_dibayar')
                ->withSum('pembayaranDetails as nilai_dibayar_sum', 'nominal_dibayar'))
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('nomor_tagihan')
                    ->label('Nomor Tagihan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('brand.nama_brand')
                    ->label('Brand')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tanggal_tagihan')
                    ->date()
                    ->sortable(),
                TextColumn::make('total_qty')
                    ->label('Total Qty')
                    ->state(fn (InvoiceBrand $record): string => number_format((float) ($record->qty_dibayar_sum ?? 0), 0, ',', '.')
                        . '/' . number_format((float) ($record->qty_tagihan_sum ?? 0), 0, ',', '.') . ' pcs'),
                TextColumn::make('total_nilai')
                    ->label('Total Nilai')
                    // Total nilai tagihan (qty x harga_satuan) sengaja tetap lewat accessor
                    // model (query agregat tersendiri, bukan withSum di atas) karena rumusnya
                    // perkalian 2 kolom, bukan SUM kolom tunggal -- withSum() cuma bisa SUM
                    // satu kolom mentah.
                    ->state(fn (InvoiceBrand $record): float => $record->total_nilai_tagihan)
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->alignEnd(),
                TextColumn::make('status_pembayaran')
                    ->label('Status')
                    ->badge()
                    // Dipanggil langsung dari accessor model (bukan withSum()) -- sama
                    // seperti kolom 'total_nilai' di atas, karena getStatusPembayaranAttribute()
                    // gabungan dari 2 sumber berbeda (Pembayaran mode='nominal' +
                    // pembayaranDetails mode='per_item'), bukan SUM satu kolom mentah yang
                    // bisa diringkas withSum().
                    //
                    // sudah_dibatalkan DICEK DULU sebelum status_pembayaran -- invoice yang
                    // dibatalkan tetap bisa saja punya status_pembayaran 'belum_dibayar' murni
                    // by construction (lihat alasanTidakBisaDibatalkan(), cuma invoice TANPA
                    // pembayaran yang boleh dibatalkan), tapi "Dibatalkan" lebih relevan
                    // ditampilkan ketimbang "Belum Dibayar" di sini.
                    ->formatStateUsing(fn (InvoiceBrand $record): string => match (true) {
                        $record->sudah_dibatalkan => 'Dibatalkan',
                        $record->status_pembayaran === 'lunas' => 'Lunas',
                        $record->status_pembayaran === 'sebagian_dibayar' => 'Sebagian Dibayar',
                        default => 'Belum Dibayar',
                    })
                    ->color(fn (InvoiceBrand $record): string => match (true) {
                        $record->sudah_dibatalkan => 'gray',
                        $record->status_pembayaran === 'lunas' => 'success',
                        $record->status_pembayaran === 'sebagian_dibayar' => 'warning',
                        default => 'danger',
                    }),
                IconColumn::make('sudah_ditagih')
                    ->label('Batch')
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedRectangleStack)
                    ->falseIcon(Heroicon::Minus)
                    ->trueColor('info')
                    ->falseColor('gray')
                    ->tooltip(fn (InvoiceBrand $record): string => $record->sudah_ditagih
                        ? 'Sudah tergabung ke Tagihan Batch'
                        : 'Belum tergabung ke Tagihan Batch manapun'),
            ])
            // Terbaru di atas -- pakai 'id' (urutan dibuat), bukan tanggal_tagihan, supaya
            // tetap konsisten "yang paling baru ditambahkan tampil duluan" meskipun ada
            // invoice dengan tanggal_tagihan yang di-backdate manual.
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('brand_id')
                    ->label('Brand')
                    ->relationship('brand', 'nama_brand')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->options([
                        'lunas' => 'Lunas',
                        'sebagian_dibayar' => 'Sebagian Dibayar',
                        'belum_dibayar' => 'Belum Dibayar',
                    ])
                    // Status turunan dari gabungan 2 mode Pembayaran (bukan kolom asli) --
                    // disaring lewat daftar ID yang cocok, dihitung dari accessor
                    // status_pembayaran yang sudah teruji di model. Cukup ringan untuk skala
                    // aplikasi ini (lihat catatan serupa tentang Filament Table
                    // Summarizer\Sum di StokArtikel/RekapGaji).
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! $value) {
                            return $query;
                        }

                        $idsCocok = InvoiceBrand::query()
                            ->get()
                            ->filter(fn (InvoiceBrand $invoiceBrand): bool => $invoiceBrand->status_pembayaran === $value)
                            ->pluck('id');

                        return $query->whereIn('id', $idsCocok);
                    }),
                TernaryFilter::make('dibatalkan_at')
                    ->label('Dibatalkan')
                    ->nullable(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                // ->url() + ->openUrlInNewTab() (bukan ->action()) supaya Filament merender
                // anchor <a target="_blank"> sungguhan -- PDF buka di tab baru & bisa langsung
                // Ctrl+P. Pola sama dengan tombol "Cetak kwitansi" di PembayaransTable.
                Action::make('cetakInvoice')
                    ->label('Cetak Invoice')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (InvoiceBrand $record): string => route('invoice-brand.cetak', $record))
                    ->openUrlInNewTab(),
                Action::make('batalkan')
                    ->label('Batalkan')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (InvoiceBrand $record): bool => ! $record->sudah_dibatalkan)
                    ->disabled(fn (InvoiceBrand $record): bool => $record->alasanTidakBisaDibatalkan() !== null)
                    ->schema([
                        Textarea::make('alasan_pembatalan')
                            ->label('Alasan Pembatalan')
                            ->nullable(),
                    ])
                    ->action(function (InvoiceBrand $record, array $data) {
                        if ($alasan = $record->alasanTidakBisaDibatalkan()) {
                            Notification::make()->title('Tidak bisa membatalkan tagihan')->body($alasan)->danger()->send();

                            return;
                        }

                        $record->update([
                            'dibatalkan_at' => now(),
                            'alasan_pembatalan' => $data['alasan_pembatalan'] ?? null,
                        ]);

                        Notification::make()->title('Tagihan "' . $record->nomor_tagihan . '" dibatalkan.')->success()->send();
                    }),
                Action::make('aktifkanKembali')
                    ->label('Aktifkan Kembali')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->visible(fn (InvoiceBrand $record): bool => $record->sudah_dibatalkan)
                    ->requiresConfirmation()
                    ->action(function (InvoiceBrand $record) {
                        $record->update(['dibatalkan_at' => null, 'alasan_pembatalan' => null]);

                        Notification::make()->title('Tagihan "' . $record->nomor_tagihan . '" diaktifkan kembali.')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records) {
                            /** @var Collection<int, InvoiceBrand> $bermasalah */
                            $bermasalah = $records->filter(
                                fn (InvoiceBrand $invoiceBrand): bool => $invoiceBrand->alasanTidakBisaDihapus() !== null,
                            );

                            if ($bermasalah->isNotEmpty()) {
                                Notification::make()
                                    ->title('Sebagian tagihan tidak bisa dihapus')
                                    ->body(
                                        'Tagihan berikut masih punya data pembayaran terkait: '
                                        . $bermasalah->pluck('nomor_tagihan')->implode(', ')
                                        . '. Batalkan pilihan tagihan tersebut lalu coba lagi.'
                                    )
                                    ->danger()
                                    ->send();

                                $action->halt();
                            }
                        }),
                ]),
            ]);
    }
}
