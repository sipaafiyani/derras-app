<x-filament-panels::page>
    {{--
        PENTING: <style> ini WAJIB di dalam <x-filament-panels::page> (bukan sebagai
        sibling sebelum tag ini) -- Livewire mensyaratkan SATU root element tunggal untuk
        mekanisme morph/hydrate DOM-nya. Lihat catatan identik di stok-artikel.blade.php /
        kartu-stok.blade.php (sudah terbukti lewat pengujian browser sungguhan: <style> di
        luar wrapper merusak hydration seluruh form di halaman, tanpa error apa pun di
        console).
    --}}
    <style>
    .absensi-grid-wrap {
        overflow-x: auto;
    }

    .absensi-grid {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.8125rem;
        white-space: nowrap;
    }

    .absensi-grid th, .absensi-grid td {
        border: 1px solid #e5e7eb;
        padding: 0.375rem 0.5rem;
        text-align: center;
    }

    .absensi-grid thead th {
        background-color: #f9fafb;
        color: #6b7280;
        font-weight: 600;
    }

    .absensi-grid td.nama-cell, .absensi-grid th.nama-cell {
        text-align: left;
        white-space: normal;
        min-width: 150px;
    }

    .absensi-checkbox {
        width: 1.125rem;
        height: 1.125rem;
        cursor: pointer;
    }

    .absensi-checkbox:disabled {
        cursor: not-allowed;
        opacity: 0.5;
    }

    .absensi-row-final td {
        background-color: #f3f4f6;
        color: #9ca3af;
    }

    .absensi-minggu-label {
        font-size: 1rem;
        font-weight: 600;
    }

    :root.dark .absensi-grid th, :root.dark .absensi-grid td {
        border-color: rgba(255, 255, 255, 0.1);
    }

    :root.dark .absensi-grid thead th {
        background-color: rgba(255, 255, 255, 0.03);
        color: #9ca3af;
    }

    :root.dark .absensi-row-final td {
        background-color: rgba(255, 255, 255, 0.03);
        color: #6b7280;
    }
    </style>

    <x-filament::section>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-2">
                <x-filament::button type="button" wire:click="mingguSebelumnya" color="gray" size="sm">
                    &larr; Minggu Sebelumnya
                </x-filament::button>
                <x-filament::button type="button" wire:click="mingguIni" color="gray" size="sm">
                    Minggu Ini
                </x-filament::button>
                <x-filament::button type="button" wire:click="mingguBerikutnya" color="gray" size="sm">
                    Minggu Berikutnya &rarr;
                </x-filament::button>
            </div>

            <p class="absensi-minggu-label">
                {{ $this->getMingguMulai()->locale('id')->translatedFormat('d M Y') }}
                &ndash;
                {{ $this->getMingguSelesai()->locale('id')->translatedFormat('d M Y') }}
            </p>

            <div class="w-56">
                {{ $this->form }}
            </div>
        </div>
    </x-filament::section>

    <x-filament::section>
        @php($pegawaiList = $this->getPegawaiHarianAktif())
        @php($hariList = $this->getHariDalamMinggu())

        @if ($pegawaiList->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Belum ada pegawai bertipe "Harian". Atur tipe pegawai di halaman
                <strong>Pengaturan Gaji</strong> dulu.
            </p>
        @else
            <div class="absensi-grid-wrap">
                <table class="absensi-grid">
                    <thead>
                        <tr>
                            <th style="width:2.5rem; text-align:center;">No</th>
                            <th class="nama-cell">Pegawai</th>
                            @foreach ($hariList as $hari)
                                <th>{{ $hari->locale('id')->translatedFormat('D') }}<br>{{ $hari->format('d/m') }}</th>
                            @endforeach
                            <th>Hari</th>
                            <th>Gaji Kotor</th>
                            <th>Saldo Kasbon</th>
                            <th>Potongan</th>
                            <th>Gaji Bersih</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pegawaiList as $pegawai)
                            @php($final = $this->isMingguFinal($pegawai->id))
                            @php($ringkasan = $this->getRingkasan($pegawai))
                            <tr wire:key="absensi-row-{{ $pegawai->id }}" @class(['absensi-row-final' => $final])>
                                <td style="text-align:center;">{{ $loop->iteration }}</td>
                                <td class="nama-cell">
                                    {{ $pegawai->kode_pegawai ? "{$pegawai->kode_pegawai} - {$pegawai->nama}" : $pegawai->nama }}
                                    @if ($final)
                                        <x-filament::badge color="gray" size="sm">Final</x-filament::badge>
                                    @endif
                                </td>
                                @foreach ($hariList as $hari)
                                    @php($tanggal = $hari->toDateString())
                                    <td>
                                        <input
                                            type="checkbox"
                                            class="absensi-checkbox"
                                            @checked($this->isHadir($pegawai->id, $tanggal))
                                            @disabled($final)
                                            wire:click="toggleHadir({{ $pegawai->id }}, '{{ $tanggal }}')"
                                        >
                                    </td>
                                @endforeach
                                <td>{{ $ringkasan['hari_hadir'] }}</td>
                                <td>Rp {{ number_format($ringkasan['gaji_kotor'], 0, ',', '.') }}</td>
                                <td>Rp {{ number_format($ringkasan['saldo_kasbon'], 0, ',', '.') }}</td>
                                <td>Rp {{ number_format($ringkasan['potongan_kasbon'], 0, ',', '.') }}</td>
                                <td><strong>Rp {{ number_format($ringkasan['gaji_bersih'], 0, ',', '.') }}</strong></td>
                                <td>
                                    @if ($final)
                                        <span class="text-xs text-gray-400">Sudah final</span>
                                    @else
                                        <x-filament::button
                                            type="button"
                                            size="sm"
                                            color="success"
                                            wire:click="finalisasi({{ $pegawai->id }})"
                                            wire:confirm="Finalisasi gajian {{ $pegawai->nama }} untuk minggu ini? Setelah final, absensi minggu ini tidak bisa diubah lagi dan potongan kasbon (kalau ada) langsung dicatat."
                                        >
                                            Finalisasi
                                        </x-filament::button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
