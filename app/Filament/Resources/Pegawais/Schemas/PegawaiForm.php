<?php

namespace App\Filament\Resources\Pegawais\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PegawaiForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pegawai')
                    ->columns(2)
                    ->schema([
                        // Kode pegawai resmi (mis. dari kartu absen manual) -- solusi
                        // pembeda pegawai dengan nama mirip/pendek (lihat kasus
                        // hendi/nandi/nendi). Diletakkan PALING DEPAN (sebelum nama) biar
                        // menonjol sebagai identitas utama, meski nullable (pegawai lama
                        // yang belum punya kode boleh dikosongkan dulu).
                        TextInput::make('kode_pegawai')
                            ->label('Kode Pegawai')
                            ->nullable()
                            ->unique(ignoreRecord: true)
                            ->helperText('Opsional, tapi kalau diisi harus unik -- dipakai sebagai pembeda cepat saat nama pegawai mirip/pendek.'),
                        TextInput::make('nama')
                            ->required(),
                        TextInput::make('no_hp')
                            ->tel()
                            ->nullable(),
                        Select::make('status')
                            ->options([
                                'aktif' => 'Aktif',
                                'nonaktif' => 'Nonaktif',
                            ])
                            ->default('aktif')
                            ->required(),
                        // role_kerja -- jenis pekerjaan (modul Cutting & Sablon), BUKAN cara
                        // bayar (itu field 'tipe', diatur terpisah di halaman Pengaturan
                        // Gaji). Dipakai Select pegawai_id di form Cutting/Sablon Harian
                        // buat memfilter cuma pegawai dengan role yang sesuai.
                        Select::make('role_kerja')
                            ->label('Role Kerja')
                            ->options([
                                'jahit' => 'Jahit',
                                'cutting' => 'Cutting',
                                'sablon' => 'Sablon',
                            ])
                            ->default('jahit')
                            ->required()
                            ->helperText('Jenis pekerjaan pegawai ini -- dipakai memfilter pilihan pegawai di form Cutting Harian/Sablon Harian.'),
                    ]),
            ]);
    }
}
