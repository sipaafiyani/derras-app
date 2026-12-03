<x-filament-panels::page>
    {{--
        Catatan: tabel rincian di bawah pakai <style> CSS eksplisit (bukan cuma class utility
        Tailwind seperti border-b/px-3/py-2), mengikuti pola yang sama seperti di
        tagihan-brand.blade.php -- halaman Filament custom seperti ini di-render pakai bundle CSS
        Filament yang sudah dikompilasi sebelumnya dan TIDAK men-scan file Blade di
        resources/views/filament/pages/, jadi class utility yang cuma dipakai di sini tidak pernah
        ikut ter-compile. Nama class sengaja dibuat unik (.rekap-subkontraktor-*) supaya tidak
        bentrok dengan halaman lain yang pakai pola serupa.

        PENTING: <style> ini WAJIB di dalam <x-filament-panels::page> (bukan sebagai sibling
        sebelum tag ini) -- Livewire mensyaratkan SATU root element tunggal untuk mekanisme
        morph/hydrate DOM-nya. Menaruh <style> di luar wrapper terbukti (lewat pengujian
        browser sungguhan) merusak hydration SELURUH form: field DatePicker/Select tampil
        kosong walau state Livewire di baliknya sudah benar, tanpa error apapun di console.
    --}}
    <style>
    .rekap-subkontraktor-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.875rem;
    }

    .rekap-subkontraktor-table th,
    .rekap-subkontraktor-table td {
        padding: 0.5rem 0.75rem;
        border-bottom: 1px solid #e5e7eb;
        text-align: left;
    }

    .rekap-subkontraktor-table th {
        color: #6b7280;
        font-weight: 500;
    }

    .rekap-subkontraktor-table td.number,
    .rekap-subkontraktor-table th.number {
        text-align: right;
    }

    .rekap-subkontraktor-table tfoot td {
        font-weight: 600;
        border-top: 2px solid #d1d5db;
        border-bottom: none;
    }

    .rekap-subkontraktor-status-label {
        font-size: 0.875rem;
        color: #6b7280;
    }

    :root.dark .rekap-subkontraktor-table th,
    :root.dark .rekap-subkontraktor-table td {
        border-bottom-color: rgba(255, 255, 255, 0.1);
    }

    :root.dark .rekap-subkontraktor-table th {
        color: #9ca3af;
    }

    :root.dark .rekap-subkontraktor-table tfoot td {
        border-top-color: rgba(255, 255, 255, 0.2);
    }

    :root.dark .rekap-subkontraktor-status-label {
        color: #9ca3af;
    }
    </style>

    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    <x-filament::section>
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1rem;">
            <div style="display: flex; align-items: center; gap: 0.5rem;">
                <span class="rekap-subkontraktor-status-label">Status periode:</span>
                @if ($this->isPeriodeFinal())
                    <x-filament::badge color="success">Final</x-filament::badge>
                @else
                    <x-filament::badge color="gray">Draft</x-filament::badge>
                @endif
            </div>

            <x-filament::button
                wire:click="finalisasiPeriode"
                wire:confirm="Finalisasi periode pembayaran subkontraktor ini?"
                :disabled="$this->isPeriodeFinal()"
                :icon="\Filament\Support\Icons\Heroicon::OutlinedLockClosed"
            >
                Finalisasi periode
            </x-filament::button>
        </div>

        <div style="overflow-x: auto;">
            <table class="rekap-subkontraktor-table">
                <thead>
                    <tr>
                        <th style="width:2.5rem; text-align:center;">No</th>
                        <th>Nama Konveksi</th>
                        <th class="number">Jumlah Artikel</th>
                        <th class="number">Total Bayar</th>
                        <th class="number">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->getRekapSubkontraktor() as $row)
                        <tr wire:key="rekap-subkontraktor-{{ $row->subkontraktor_id }}">
                            <td style="text-align:center;">{{ $loop->iteration }}</td>
                            <td>{{ $row->nama_konveksi }}</td>
                            <td class="number">{{ $row->jumlah_artikel }}</td>
                            <td class="number">Rp {{ number_format($row->total_bayar, 0, ',', '.') }}</td>
                            <td class="number">
                                <x-filament::button
                                    tag="a"
                                    :href="route('laporan.rekap-subkontraktor.cetak', [
                                        'subkontraktor' => $row->subkontraktor_id,
                                        'tanggal_mulai' => $this->getTanggalMulai(),
                                        'tanggal_selesai' => $this->getTanggalSelesai(),
                                    ])"
                                    target="_blank"
                                    size="sm"
                                    color="gray"
                                    :icon="\Filament\Support\Icons\Heroicon::OutlinedPrinter"
                                >
                                    Cetak rekap
                                </x-filament::button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 1.5rem 0.75rem;">
                                Tidak ada data produksi eksternal pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3">Total Keseluruhan</td>
                        <td class="number">Rp {{ number_format($this->getTotalBayarKeseluruhan(), 0, ',', '.') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
