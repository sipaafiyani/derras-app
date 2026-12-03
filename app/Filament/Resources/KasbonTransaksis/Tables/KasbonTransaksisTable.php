<?php

namespace App\Filament\Resources\KasbonTransaksis\Tables;

use App\Models\KasbonTransaksi;
use App\Support\Angka;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class KasbonTransaksisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // scopeDenganSaldoBerjalan() PARTITION BY pegawai_id -- lihat dokblok lengkap
            // di KasbonTransaksi::scopeDenganSaldoBerjalan(). Sama seperti
            // HutangBahanBakusTable, TIDAK ADA search/filter yang menambah WHERE di
            // sini SELAIN filter pegawai (yang justru AMAN -- lihat catatan di filter
            // pegawai_id di bawah).
            ->modifyQueryUsing(fn (Builder $query) => $query->denganSaldoBerjalan())
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('pegawai.nama')
                    ->label('Pegawai')
                    ->formatStateUsing(fn (KasbonTransaksi $record): string => filled($record->pegawai?->kode_pegawai)
                        ? "{$record->pegawai->kode_pegawai} - {$record->pegawai->nama}"
                        : ($record->pegawai->nama ?? '-')),
                TextColumn::make('tanggal')
                    ->date(),
                TextColumn::make('jenis')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'pinjam' ? 'Pinjam' : 'Potong')
                    ->color(fn (string $state): string => $state === 'pinjam' ? 'danger' : 'success'),
                TextColumn::make('nominal')
                    ->state(fn (KasbonTransaksi $record): string => ($record->jenis === 'pinjam' ? '+ ' : '- ') . Angka::rupiah($record->nominal))
                    ->color(fn (KasbonTransaksi $record): string => $record->jenis === 'pinjam' ? 'danger' : 'success')
                    ->alignEnd(),
                TextColumn::make('saldo_berjalan')
                    ->label('Saldo Berjalan')
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('keterangan')
                    ->placeholder('-')
                    ->limit(50)
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('dihasilkan_otomatis')
                    ->label('Sumber')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Otomatis (gajian)' : 'Manual')
                    ->color(fn (bool $state): string => $state ? 'gray' : 'info'),
            ])
            ->filters([
                // Filter pegawai AMAN (beda dari filter jenis yang sengaja tidak ada di
                // HutangBahanBakusTable) -- PARTITION BY pegawai_id berarti saldo_berjalan
                // 1 pegawai tidak tergantung baris pegawai LAIN sama sekali, jadi
                // menyaring ke 1 pegawai TIDAK mengubah saldo_berjalan yang tampil (window
                // function tetap mengakumulasi seluruh baris pegawai itu dalam partisinya,
                // WHERE pegawai_id = X cuma membuang partisi lain yang memang tidak relevan
                // ditampilkan -- bukan memotong akumulasi partisi yang ditampilkan).
                SelectFilter::make('pegawai_id')
                    ->label('Pegawai')
                    ->relationship('pegawai', 'nama')
                    ->searchable()
                    ->preload(),
            ])
            // TIDAK ->defaultSort()/->sortable() di kolom mana pun -- alasan SAMA PERSIS
            // dengan HutangBahanBakusTable (lihat dokblok lengkap di sana): urutan tabel
            // ini SEPENUHNYA dikendalikan oleh orderBy(pegawai_id, tanggal, id) di dalam
            // scopeDenganSaldoBerjalan() lewat modifyQueryUsing() di atas, supaya
            // saldo_berjalan tetap masuk akal dibaca baris demi baris.
            ->recordActions([
                EditAction::make()
                    ->visible(fn (KasbonTransaksi $record): bool => ! $record->dihasilkan_otomatis),
                DeleteAction::make()
                    ->visible(fn (KasbonTransaksi $record): bool => ! $record->dihasilkan_otomatis),
            ]);
    }
}
