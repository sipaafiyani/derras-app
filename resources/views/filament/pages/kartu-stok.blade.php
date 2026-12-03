<x-filament-panels::page>
    {{--
        Pola sama dengan stok-artikel.blade.php: <style> WAJIB di dalam
        <x-filament-panels::page> (Livewire butuh satu root element), class utility Tailwind
        di Blade custom page tidak ikut ter-scan bundle CSS Filament.
    --}}
    <style>
        .kartu-stok-meta { font-size: 0.875rem; color: #6b7280; margin: 0 0 0.25rem 0; }
        .kartu-stok-value { font-size: 1.25rem; font-weight: 600; margin: 0; }
        .kartu-stok-table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
        .kartu-stok-table th, .kartu-stok-table td { padding: 0.5rem 0.75rem; border-bottom: 1px solid #e5e7eb; }
        .kartu-stok-table th { text-align: left; color: #6b7280; font-weight: 600; }
        .kartu-stok-table td.num, .kartu-stok-table th.num { text-align: right; font-variant-numeric: tabular-nums; }
        .kartu-stok-table tfoot td { font-weight: 700; border-top: 2px solid #d1d5db; border-bottom: none; }
        .kartu-stok-table tr.awal td { color: #6b7280; font-style: italic; }
        :root.dark .kartu-stok-meta { color: #9ca3af; }
        :root.dark .kartu-stok-table th { color: #9ca3af; }
        :root.dark .kartu-stok-table th, :root.dark .kartu-stok-table td { border-color: #374151; }
        :root.dark .kartu-stok-table tfoot td { border-color: #4b5563; }
        :root.dark .kartu-stok-table tr.awal td { color: #9ca3af; }
    </style>

    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    @php($kartu = $this->getKartu())

    @if ($kartu === null)
        <x-filament::section>
            <p class="kartu-stok-meta">Pilih artikel/varian di atas untuk menampilkan kartu stok.</p>
        </x-filament::section>
    @else
        <x-filament::section>
            <div style="display:flex; flex-wrap:wrap; gap:2rem;">
                <div>
                    <p class="kartu-stok-meta">Varian</p>
                    <p class="kartu-stok-value">{{ $kartu['variant']->nama_lengkap }}</p>
                </div>
                <div>
                    <p class="kartu-stok-meta">Saldo Awal{{ $kartu['dari'] ? ' (per ' . $kartu['dari']->translatedFormat('d M Y') . ')' : '' }}</p>
                    <p class="kartu-stok-value">{{ number_format($kartu['saldo_awal'], 0, ',', '.') }} pcs</p>
                </div>
                <div>
                    <p class="kartu-stok-meta">Total Masuk</p>
                    <p class="kartu-stok-value">{{ number_format($kartu['total_masuk'], 0, ',', '.') }} pcs</p>
                </div>
                <div>
                    <p class="kartu-stok-meta">Total Keluar</p>
                    <p class="kartu-stok-value">{{ number_format($kartu['total_keluar'], 0, ',', '.') }} pcs</p>
                </div>
                <div>
                    <p class="kartu-stok-meta">Saldo Akhir</p>
                    <p class="kartu-stok-value">{{ number_format($kartu['saldo_akhir'], 0, ',', '.') }} pcs</p>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section>
            <div style="overflow-x:auto;">
                <table class="kartu-stok-table">
                    <thead>
                        <tr>
                            <th style="width:2.5rem; text-align:center;">No</th>
                            <th>Tanggal</th>
                            <th>Keterangan</th>
                            <th class="num">Masuk</th>
                            <th class="num">Keluar</th>
                            <th class="num">Saldo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="awal">
                            <td style="text-align:center;">—</td>
                            <td>—</td>
                            <td>Saldo awal</td>
                            <td class="num">—</td>
                            <td class="num">—</td>
                            <td class="num">{{ number_format($kartu['saldo_awal'], 0, ',', '.') }}</td>
                        </tr>
                        @forelse ($kartu['baris'] as $baris)
                            <tr>
                                <td style="text-align:center;">{{ $loop->iteration }}</td>
                                <td>{{ $baris['tanggal']->translatedFormat('d M Y') }}</td>
                                <td>{{ $baris['keterangan'] }}</td>
                                <td class="num">{{ $baris['masuk'] ? number_format($baris['masuk'], 0, ',', '.') : '' }}</td>
                                <td class="num">{{ $baris['keluar'] ? number_format($baris['keluar'], 0, ',', '.') : '' }}</td>
                                <td class="num">{{ number_format($baris['saldo'], 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align:center; color:#6b7280; padding:1.5rem;">Tidak ada mutasi pada rentang ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3">Total</td>
                            <td class="num">{{ number_format($kartu['total_masuk'], 0, ',', '.') }}</td>
                            <td class="num">{{ number_format($kartu['total_keluar'], 0, ',', '.') }}</td>
                            <td class="num">{{ number_format($kartu['saldo_akhir'], 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
