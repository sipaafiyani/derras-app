<?php

namespace App\Filament\Resources\KasbonTransaksis\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use App\Models\KasbonTransaksi;
use App\Models\Pegawai;
use App\Support\Angka;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class KasbonTransaksiForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Dibatasi tipe='harian' -- lihat dokblok Pegawai::getIsHarianAttribute().
                // Kasbon mekanisme baru ini SENGAJA cuma untuk pegawai harian (dipotong
                // otomatis dari gaji mingguan); pegawai borongan tidak punya alur gaji
                // mingguan sama sekali jadi tidak relevan dipilih di sini.
                Select::make('pegawai_id')
                    ->label('Pegawai')
                    ->relationship(
                        name: 'pegawai',
                        titleAttribute: 'nama',
                        modifyQueryUsing: fn (Builder $query) => $query->where('tipe', 'harian'),
                    )
                    ->getOptionLabelFromRecordUsing(fn (Pegawai $record): string => filled($record->kode_pegawai)
                        ? "{$record->kode_pegawai} - {$record->nama}"
                        : $record->nama)
                    ->searchable(['kode_pegawai', 'nama'])
                    ->required()
                    ->disabled(fn (?KasbonTransaksi $record): bool => $record?->dihasilkan_otomatis ?? false),
                DatePicker::make('tanggal')
                    ->default(now())
                    ->required()
                    ->disabled(fn (?KasbonTransaksi $record): bool => $record?->dihasilkan_otomatis ?? false),
                Radio::make('jenis')
                    ->options([
                        'pinjam' => 'Pinjam (menambah kasbon)',
                        'potong' => 'Potong (mengurangi kasbon)',
                    ])
                    ->descriptions([
                        'pinjam' => 'Pegawai menerima uang kasbon/uang muka.',
                        'potong' => 'Potongan manual di luar siklus gajian mingguan (potongan otomatis saat finalisasi tidak lewat form ini).',
                    ])
                    ->required()
                    ->inline()
                    ->disabled(fn (?KasbonTransaksi $record): bool => $record?->dihasilkan_otomatis ?? false),
                AngkaInput::rupiah('nominal')
                    ->required()
                    // Closure ->rule() + Angka::parse() -- pola yang sama dan alasan yang
                    // sama persis dengan HutangBahanBakuForm::nominal (lihat dokblok
                    // lengkap di sana), bukan ->minValue().
                    ->rule(function (): Closure {
                        return function (string $attribute, $value, Closure $fail) {
                            if ((float) (Angka::parse($value) ?? 0) <= 0) {
                                $fail('Nominal harus lebih dari 0.');
                            }
                        };
                    })
                    ->disabled(fn (?KasbonTransaksi $record): bool => $record?->dihasilkan_otomatis ?? false),
                Textarea::make('keterangan')
                    ->nullable()
                    ->columnSpanFull()
                    ->disabled(fn (?KasbonTransaksi $record): bool => $record?->dihasilkan_otomatis ?? false),
            ])
            ->columns(2);
    }
}
