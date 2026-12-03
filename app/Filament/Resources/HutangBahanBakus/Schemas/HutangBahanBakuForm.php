<?php

namespace App\Filament\Resources\HutangBahanBakus\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use App\Support\Angka;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class HutangBahanBakuForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('tanggal')
                    ->default(now())
                    ->required(),
                Radio::make('jenis')
                    ->options([
                        'barang_masuk' => 'Barang Masuk (menambah hutang)',
                        'pembayaran' => 'Pembayaran (mengurangi hutang)',
                    ])
                    ->descriptions([
                        'barang_masuk' => 'Kain diterima dari vendor.',
                        'pembayaran' => 'Tagihan yang dibayar ke vendor -- di catatan lama disebut "Potongan Kain".',
                    ])
                    ->required()
                    ->inline(),
                // ->rupiah() dipakai (bukan ::make() polos) -- nominal di sini murni angka
                // uang, format tampilannya konsisten dengan seluruh field nominal lain di
                // project ini (prefix "Rp").
                AngkaInput::rupiah('nominal')
                    ->required()
                    // BUKAN ->minValue(1) -- AngkaInput SENGAJA tidak pakai ->numeric()
                    // (lihat dokblok AngkaInput, supaya nilai desimal dari DB tidak korup
                    // saat hydrate), akibatnya rule "min:X" bawaan ->minValue() ditafsirkan
                    // Laravel sebagai PANJANG STRING (mis. "0" = 1 karakter = LOLOS "min:1"),
                    // BUKAN perbandingan numerik -- jebakan nyata yang sempat lolos lewat
                    // temp test sebelum ketahuan (nominal "0" lolos form, baru ditolak
                    // RuntimeException MENTAH dari model, exact failure mode yang sudah
                    // pernah terjadi & didokumentasikan di ProduksiEksternalForm). Closure
                    // ->rule() custom + Angka::parse() adalah pola yang KONSISTEN dipakai di
                    // SELURUH field AngkaInput lain di project ini yang butuh validasi
                    // numerik (qty_retur, jumlah_dikirim, dll) -- bukan pengecualian di sini.
                    ->rule(function (): Closure {
                        return function (string $attribute, $value, Closure $fail) {
                            if ((float) (Angka::parse($value) ?? 0) <= 0) {
                                $fail('Nominal harus lebih dari 0.');
                            }
                        };
                    }),
                Textarea::make('keterangan')
                    ->nullable()
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }
}
