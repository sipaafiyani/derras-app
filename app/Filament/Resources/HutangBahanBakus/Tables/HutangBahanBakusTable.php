<?php

namespace App\Filament\Resources\HutangBahanBakus\Tables;

use App\Models\HutangBahanBakuTransaksi;
use App\Support\Angka;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class HutangBahanBakusTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // scopeDenganSaldoBerjalan() -- lihat dokblok lengkap di
            // HutangBahanBakuTransaksi::scopeDenganSaldoBerjalan() untuk kenapa window
            // function ini otomatis tetap benar di tengah paginasi. ->orderBy('tanggal')/
            // ->orderBy('id') SUDAH termasuk di dalam scope itu sendiri.
            ->modifyQueryUsing(fn (Builder $query) => $query->denganSaldoBerjalan())
            ->columns([
                TextColumn::make('no')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('tanggal')
                    ->date(),
                TextColumn::make('jenis')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'barang_masuk' => 'Barang Masuk',
                        default => 'Pembayaran',
                    })
                    ->color(fn (string $state): string => $state === 'barang_masuk' ? 'success' : 'danger'),
                // TIDAK ->searchable() -- lihat catatan lengkap soal "tidak ada filter"
                // di bawah, alasan yang SAMA PERSIS berlaku untuk search: search box
                // menambahkan WHERE yang dievaluasi SEBELUM window function, jadi akan
                // membuat saldo_berjalan yang tampil menyesatkan begitu ada kata kunci
                // diketik.
                TextColumn::make('keterangan')
                    ->placeholder('-')
                    ->limit(50)
                    ->wrap(),
                TextColumn::make('nominal')
                    ->label('Nominal')
                    // Tanda +/- sesuai jenis -- nominal di kolom DB selalu POSITIF (lihat
                    // dokblok model), tanda cuma ditambahkan di TAMPILAN sini supaya arah
                    // tambah/kurangnya kelihatan sekilas tanpa perlu baca kolom Jenis
                    // terpisah.
                    ->state(fn (HutangBahanBakuTransaksi $record): string => ($record->jenis === 'barang_masuk' ? '+ ' : '- ')
                        . Angka::rupiah($record->nominal))
                    ->color(fn (HutangBahanBakuTransaksi $record): string => $record->jenis === 'barang_masuk' ? 'success' : 'danger')
                    ->alignEnd(),
                TextColumn::make('saldo_berjalan')
                    ->label('Saldo Berjalan (Sisa Hutang)')
                    // Kolom virtual dari SELECT window function (scopeDenganSaldoBerjalan()),
                    // BUKAN kolom DB asli -- selalu dihitung, TIDAK BISA diedit manual dari
                    // mana pun (tidak ada di $fillable, tidak muncul di form Create/Edit
                    // sama sekali).
                    ->formatStateUsing(fn ($state): ?string => Angka::rupiah($state))
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('createdBy.name')
                    ->label('Dicatat oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            // Urutan TIDAK dikendalikan lewat ->sortable()/->defaultSort() di sini SAMA
            // SEKALI -- SENGAJA, supaya user tidak bisa klik header kolom lalu mengacaukan
            // urutan kronologis yang jadi prasyarat mutlak saldo_berjalan supaya masuk akal
            // dibaca (baris #5 cuma masuk akal kalau baris #1-4 di atasnya benar-benar
            // baris SEBELUM-nya secara waktu). Urutan tanggal ASC + id sbg tie-breaker
            // SUDAH dipaksa di scopeDenganSaldoBerjalan() lewat modifyQueryUsing() di atas,
            // dan itu satu-satunya sumber urutan tabel ini.
            //
            // TIDAK ADA filter (mis. filter Jenis) di tabel ini SAMA SEKALI -- SENGAJA.
            // WHERE clause dari filter apa pun akan diterapkan SEBELUM window function
            // dievaluasi (urutan eksekusi SQL: WHERE -> window function), jadi
            // saldo_berjalan yang tampil akan jadi SALAH/MENYESATKAN kalau baris di-filter
            // (mis. filter "cuma Barang Masuk" akan bikin saldo_berjalan cuma menjumlah
            // barang_masuk yang tampil, mengabaikan pembayaran yang tersembunyi di antaranya
            // -- padahal baris itu tetap MENAMPILKAN diri sebagai "saldo hutang saat itu").
            // Prioritas korektnes saldo_berjalan (requirement eksplisit) di atas kenyamanan
            // filter yang tidak diminta.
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
