<x-filament-panels::page>
    {{--
        Kolom "No" butuh style eksplisit (bukan cuma kelas Tailwind) -- halaman custom
        Filament tidak tercakup pemindaian Tailwind, sama persis seperti catatan di
        stok-artikel.blade.php. Lebar tetap supaya nomor 2-3 digit tidak menggeser kolom
        Nama Pegawai, warna lebih redup dari nama (yang pakai warna teks default).

        <style> ini WAJIB di dalam <x-filament-panels::page> -- lihat catatan yang sama di
        stok-artikel.blade.php soal Livewire butuh satu root element tunggal.
    --}}
    <style>
    .rekap-gaji-no-col {
        width: 2.5rem;
        text-align: center;
        color: #6b7280;
    }

    :root.dark .rekap-gaji-no-col {
        color: #9ca3af;
    }
    </style>

    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    <x-filament::section>
        <div class="flex items-center justify-between gap-4 mb-4">
            <div class="flex items-center gap-2">
                <span class="text-sm text-gray-500 dark:text-gray-400">Status periode:</span>
                @if ($this->isPeriodeFinal())
                    <x-filament::badge color="success">Final</x-filament::badge>
                @else
                    <x-filament::badge color="gray">Draft</x-filament::badge>
                @endif
            </div>

            <x-filament::button
                wire:click="finalisasiPeriode"
                wire:confirm="Finalisasi periode gaji ini? Data produksi pada rentang tanggal ini tidak bisa diubah lagi setelah difinalisasi."
                :disabled="$this->isPeriodeFinal()"
                :icon="\Filament\Support\Icons\Heroicon::OutlinedLockClosed"
            >
                Finalisasi periode
            </x-filament::button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-white/10 text-left text-gray-500 dark:text-gray-400">
                        <th class="py-2 px-3 font-medium rekap-gaji-no-col">No</th>
                        <th class="py-2 px-3 font-medium">Nama Pegawai</th>
                        <th class="py-2 px-3 font-medium text-right">Jumlah Artikel</th>
                        <th class="py-2 px-3 font-medium text-right">Total Gaji</th>
                        <th class="py-2 px-3 font-medium text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->getRekapPegawai() as $row)
                        @php($sedangExpand = $this->expandedPegawaiId === $row->pegawai_id)
                        <tr wire:key="rekap-pegawai-{{ $row->pegawai_id }}" class="border-b border-gray-100 dark:border-white/5 hover:bg-gray-50 dark:hover:bg-white/5">
                            {{-- Nomor urut baris sesuai TAMPILAN layar ($loop->iteration),
                                 BUKAN id pegawai/nilai database -- selalu mulai dari 1
                                 mengikuti urutan getRekapPegawai() (total gaji terbesar ke
                                 terkecil), otomatis benar lagi kalau urutan berubah karena
                                 periode tanggal diganti. --}}
                            <td class="py-2 px-3 rekap-gaji-no-col">{{ $loop->iteration }}</td>
                            <td class="py-2 px-3">
                                {{-- Klik nama pegawai -> toggle expand rincian harian di
                                     bawah baris ini (lihat RekapGaji::toggleExpand()).
                                     Chevron berputar 90deg saat expand -- CSS transform
                                     biasa, tidak perlu JS/Alpine tambahan. --}}
                                <button
                                    type="button"
                                    wire:click="toggleExpand({{ $row->pegawai_id }})"
                                    class="flex items-center gap-1.5 text-left cursor-pointer hover:text-primary-600 dark:hover:text-primary-400"
                                >
                                    <svg
                                        class="h-4 w-4 shrink-0 transition-transform duration-150 {{ $sedangExpand ? 'rotate-90' : '' }}"
                                        fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
                                    </svg>
                                    <span>{{ $row->nama_pegawai }}</span>
                                </button>
                            </td>
                            <td class="py-2 px-3 text-right">{{ $row->jumlah_artikel }}</td>
                            <td class="py-2 px-3 text-right">Rp {{ number_format($row->total_gaji, 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-right">
                                <x-filament::button
                                    tag="a"
                                    :href="route('laporan.rekap-gaji.slip', [
                                        'pegawai' => $row->pegawai_id,
                                        'tanggal_mulai' => $this->getTanggalMulai(),
                                        'tanggal_selesai' => $this->getTanggalSelesai(),
                                    ])"
                                    target="_blank"
                                    size="sm"
                                    color="gray"
                                    :icon="\Filament\Support\Icons\Heroicon::OutlinedPrinter"
                                >
                                    Cetak slip gaji
                                </x-filament::button>
                            </td>
                        </tr>

                        @if ($sedangExpand)
                            <tr wire:key="rekap-pegawai-{{ $row->pegawai_id }}-rincian">
                                <td colspan="5" class="p-0 bg-gray-50 dark:bg-white/[0.03] border-b border-gray-100 dark:border-white/5">
                                    <div class="px-6 py-3 space-y-3">
                                        @php($rincianPerTanggal = $this->getRincianHarian($row->pegawai_id))
                                        @forelse ($rincianPerTanggal as $tanggal => $baris)
                                            <div wire:key="rincian-tanggal-{{ $row->pegawai_id }}-{{ $tanggal }}">
                                                <div class="flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">
                                                    <span>{{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('d M Y') }}</span>
                                                    <span>Subtotal hari itu: Rp {{ number_format($baris->sum('subtotal'), 0, ',', '.') }}</span>
                                                </div>
                                                <table class="w-full text-xs">
                                                    <tbody>
                                                        @foreach ($baris as $item)
                                                            <tr wire:key="rincian-item-{{ $item->id }}" class="text-gray-600 dark:text-gray-400">
                                                                <td class="py-1 pl-4">{{ $item->artikelVariant->nama_lengkap }}</td>
                                                                <td class="py-1 px-3 text-right">{{ number_format($item->jumlah_pcs, 0, ',', '.') }} pcs</td>
                                                                <td class="py-1 pr-3 text-right w-40">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        @empty
                                            <p class="text-xs text-gray-500 dark:text-gray-400">Tidak ada rincian produksi pada periode ini.</p>
                                        @endforelse
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 px-3 text-center text-gray-500 dark:text-gray-400">
                                Tidak ada data produksi pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-gray-300 dark:border-white/20 font-semibold">
                        <td></td>
                        <td class="py-2 px-3" colspan="2">Total Keseluruhan</td>
                        <td class="py-2 px-3 text-right">Rp {{ number_format($this->getTotalGajiKeseluruhan(), 0, ',', '.') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
