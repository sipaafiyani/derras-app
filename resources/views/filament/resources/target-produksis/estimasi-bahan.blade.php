<x-filament::section>
    <x-slot name="heading">
        Estimasi Kebutuhan Bahan Baku
    </x-slot>

    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-gray-200 dark:border-white/10 text-left text-gray-500 dark:text-gray-400">
                    <th class="py-2 px-3 font-medium">No</th>
                    <th class="py-2 px-3 font-medium">Nama Bahan</th>
                    <th class="py-2 px-3 font-medium">Satuan</th>
                    <th class="py-2 px-3 font-medium text-right">Estimasi Dibutuhkan</th>
                    <th class="py-2 px-3 font-medium text-right">Sisa Stok Saat Ini</th>
                    <th class="py-2 px-3 font-medium text-right">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($estimasi as $baris)
                    @php
                        $kurang = $baris->ada_perkiraan && $baris->sisa_stok < $baris->estimasi_dibutuhkan;
                    @endphp
                    <tr
                        wire:key="estimasi-bahan-{{ $loop->index }}"
                        @class([
                            'border-b border-gray-100 dark:border-white/5',
                            'bg-danger-50 dark:bg-danger-500/10' => $kurang,
                        ])
                    >
                        <td class="py-2 px-3">{{ $loop->iteration }}</td>
                        <td class="py-2 px-3">{{ $baris->nama_bahan }}</td>
                        <td class="py-2 px-3">{{ $baris->satuan }}</td>
                        <td class="py-2 px-3 text-right">
                            {{ $baris->ada_perkiraan ? number_format($baris->estimasi_dibutuhkan, 2, ',', '.') : '-' }}
                        </td>
                        <td class="py-2 px-3 text-right">{{ number_format($baris->sisa_stok, 2, ',', '.') }}</td>
                        <td class="py-2 px-3 text-right">
                            @if (! $baris->ada_perkiraan)
                                <x-filament::badge color="gray">Belum ada perkiraan</x-filament::badge>
                            @elseif ($kurang)
                                <x-filament::badge color="danger">Stok kurang</x-filament::badge>
                            @else
                                <x-filament::badge color="success">Cukup</x-filament::badge>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-6 px-3 text-center text-gray-500 dark:text-gray-400">
                            Artikel ini belum punya data bahan baku (ArtikelBahan) terdaftar.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament::section>
