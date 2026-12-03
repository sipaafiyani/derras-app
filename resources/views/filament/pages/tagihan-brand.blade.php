<x-filament-panels::page>
    {{--
        Catatan: tabel rincian di bawah sengaja diberi <style> CSS eksplisit (bukan cuma
        class utility Tailwind seperti border-b/px-3/py-2). Halaman Filament custom seperti
        ini di-render pakai bundle CSS Filament yang sudah dikompilasi sebelumnya (public/css/filament/filament/app.css)
        dan TIDAK men-scan file Blade di resources/views/filament/pages/ — jadi class utility
        yang cuma dipakai di sini tidak pernah ikut ter-compile dan efeknya nihil (itu sebabnya
        tabel sebelumnya tampil polos tanpa border/kolom). CSS di bawah menjamin tabel selalu
        tampil benar terlepas dari isi bundle CSS tersebut.

        PENTING: <style> ini WAJIB ditaruh DI DALAM <x-filament-panels::page> (bukan sebagai
        sibling sebelum tag ini). Livewire mensyaratkan Blade view komponennya punya SATU root
        element tunggal untuk mekanisme morph/hydrate DOM-nya bisa bekerja -- taruh <style> di
        luar wrapper ini membuat halaman punya 2 elemen root, dan itu terbukti (lewat pengujian
        browser sungguhan) merusak hydration SELURUH form di halaman: field jadi tidak pernah
        ter-hydrate nilai awalnya (DatePicker/Select tampil kosong walau state Livewire di
        baliknya sudah benar), meski tidak ada error di console sama sekali.
    --}}
    <style>
    .tagihan-rincian-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.875rem;
    }

    .tagihan-rincian-table th,
    .tagihan-rincian-table td {
        padding: 0.5rem 0.75rem;
        border-bottom: 1px solid #e5e7eb;
        text-align: left;
    }

    .tagihan-rincian-table th {
        color: #6b7280;
        font-weight: 500;
    }

    .tagihan-rincian-table td.number,
    .tagihan-rincian-table th.number {
        text-align: right;
    }

    .tagihan-rincian-table tfoot td {
        font-weight: 600;
        border-top: 2px solid #d1d5db;
        border-bottom: none;
    }

    :root.dark .tagihan-rincian-table th,
    :root.dark .tagihan-rincian-table td {
        border-bottom-color: rgba(255, 255, 255, 0.1);
    }

    :root.dark .tagihan-rincian-table th {
        color: #9ca3af;
    }

    :root.dark .tagihan-rincian-table tfoot td {
        border-top-color: rgba(255, 255, 255, 0.2);
    }

    .riwayat-pembayaran-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.875rem;
    }

    .riwayat-pembayaran-table th,
    .riwayat-pembayaran-table td {
        padding: 0.5rem 0.75rem;
        border-bottom: 1px solid #e5e7eb;
        text-align: left;
    }

    .riwayat-pembayaran-table th {
        color: #6b7280;
        font-weight: 500;
    }

    .riwayat-pembayaran-table td.number,
    .riwayat-pembayaran-table th.number {
        text-align: right;
    }

    /* Baris yang statusnya masih belum_dibayar diberi tint kuning muda supaya gampang
       terlihat mana yang outstanding di antara riwayat yang panjang. */
    .riwayat-pembayaran-table tr.baris-belum-dibayar {
        background-color: #fffbeb;
    }

    :root.dark .riwayat-pembayaran-table th,
    :root.dark .riwayat-pembayaran-table td {
        border-bottom-color: rgba(255, 255, 255, 0.1);
    }

    :root.dark .riwayat-pembayaran-table th {
        color: #9ca3af;
    }

    :root.dark .riwayat-pembayaran-table tr.baris-belum-dibayar {
        background-color: rgba(217, 119, 6, 0.12);
    }
    </style>

    {{-- ================= SECTION 1: BUAT TAGIHAN BARU =================
         Form filter (Brand + rentang tanggal) + preview rincian artikel yang AKAN dicetak
         untuk periode itu, digabung jadi SATU section supaya jelas ini area "kerja aktif"
         (beda dari Riwayat Tagihan di section 2 yang murni lihat-lihat data lama). --}}
    <x-filament::section heading="Buat Tagihan Baru" description="Pilih brand & rentang tanggal, lalu cetak tagihan untuk periode tersebut.">
        {{ $this->form }}

        <div class="mt-6">
            @if (! $this->getBrandId())
                <p class="text-sm text-gray-500 dark:text-gray-400">Pilih brand terlebih dahulu untuk melihat tagihan.</p>
            @else
                <div class="flex items-center justify-between gap-4 mb-4">
                    <div class="flex items-center gap-2">
                        <span class="text-sm text-gray-500 dark:text-gray-400">Status tagihan:</span>
                        @if ($this->getTagihanRecord() === null)
                            <x-filament::badge color="gray">Belum dicetak</x-filament::badge>
                        @elseif ($this->isLunas())
                            <x-filament::badge color="success">Lunas</x-filament::badge>
                        @else
                            <x-filament::badge color="warning">Belum Dibayar</x-filament::badge>
                        @endif
                    </div>

                    <div class="flex items-center gap-2">
                        @if ($this->getTagihanRecord() !== null && ! $this->isLunas())
                            <x-filament::button
                                wire:click="tandaiLunas"
                                wire:confirm="Tandai tagihan brand ini sebagai lunas?"
                                color="success"
                                :icon="\Filament\Support\Icons\Heroicon::OutlinedCheckCircle"
                            >
                                Tandai lunas
                            </x-filament::button>
                        @endif

                        <x-filament::button
                            tag="a"
                            :href="route('laporan.tagihan-brand.cetak', [
                                'brand' => $this->getBrandId(),
                                'tanggal_mulai' => $this->getTanggalMulai(),
                                'tanggal_selesai' => $this->getTanggalSelesai(),
                            ])"
                            target="_blank"
                            color="gray"
                            :icon="\Filament\Support\Icons\Heroicon::OutlinedPrinter"
                        >
                            Cetak tagihan
                        </x-filament::button>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="tagihan-rincian-table">
                        <thead>
                            <tr>
                                {{-- Nama Artikel/Warna/Ukuran digabung jadi 1 kolom "Artikel"
                                     (format "{artikel} - {warna} - {ukuran}", persis format
                                     ArtikelVariant::getNamaLengkapAttribute()) -- tabel jadi
                                     lebih ramping, kolom Jumlah Dikirim/Total Subtotal dapat
                                     ruang lebih lega. Murni tampilan, $row masih objek query
                                     mentah yang sama dari getRincianTagihan() (tidak diubah). --}}
                                <th style="width:2.5rem; text-align:center;">No</th>
                                <th>Artikel</th>
                                <th class="number">Jumlah Dikirim</th>
                                <th class="number">Total Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->getRincianTagihan() as $row)
                                <tr wire:key="tagihan-variant-{{ $row->artikel_variant_id }}">
                                    <td style="text-align:center;">{{ $loop->iteration }}</td>
                                    {{-- warna bisa null (artikel "polos" tanpa varian warna, lihat
                                         getRincianTagihan() -- leftJoin ke warnas) -- filter()
                                         membuang segmen kosong supaya tidak muncul " -  - " ganda. --}}
                                    <td>{{ collect([$row->nama_artikel, $row->warna, $row->ukuran])->filter()->implode(' - ') }}</td>
                                    <td class="number">{{ number_format($row->total_jumlah_dikirim, 0, ',', '.') }}</td>
                                    <td class="number">Rp {{ number_format($row->total_subtotal, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-gray-500 dark:text-gray-400">
                                        Tidak ada pengiriman pada periode
                                        {{ \Illuminate\Support\Carbon::parse($this->getTanggalMulai())->locale('id')->translatedFormat('d M Y') }}
                                        &ndash;
                                        {{ \Illuminate\Support\Carbon::parse($this->getTanggalSelesai())->locale('id')->translatedFormat('d M Y') }}.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3">Total Tagihan</td>
                                <td class="number">Rp {{ number_format($this->getTotalTagihan(), 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>
    </x-filament::section>

    {{-- ================= SECTION 2: RIWAYAT TAGIHAN =================
         Murni lihat-lihat periode yang sudah pernah dicetak sebelumnya -- dipisah visual
         total dari section "Buat Tagihan Baru" di atas (card/border sendiri, lewat
         <x-filament::section> terpisah). --}}
    <x-filament::section heading="Riwayat Tagihan">
        @if (! $this->getBrandId())
            <p class="text-sm text-gray-500 dark:text-gray-400">Pilih brand terlebih dahulu untuk melihat riwayat tagihan.</p>
        @else
            @php
                // Split status di level Blade (bukan query baru) -- getRiwayatPembayaran()
                // sudah dipanggil sekali & collection-nya di-cache implisit oleh Livewire
                // untuk sisa render ini, jadi partition() di sini TIDAK menambah query.
                // Logika/angka status/total SAMA PERSIS seperti sebelumnya, cuma dikelompokkan
                // untuk tampilan.
                [$riwayatLunas, $riwayatBelumDibayar] = $this->getRiwayatPembayaran()->partition(fn ($r) => $r->status === 'lunas');
            @endphp

            {{-- Ringkasan SATU baris kalimat (gantikan 2 angka besar berdampingan yang dulu
                 bikin bingung -- keduanya sama nilainya kalau belum ada yang dibayar sama
                 sekali). Angka "belum dibayar" jadi fokus utama (besar, warna warning),
                 "dari total Rp Y" jadi keterangan sekunder (kecil, abu-abu) dalam kalimat
                 yang sama -- bukan 2 angka terpisah yang sama-sama besar/bold lagi. --}}
            <div class="mb-6">
                <p class="text-lg">
                    <span class="font-semibold text-warning-600 dark:text-warning-400">Rp {{ number_format($this->getTotalBelumDibayarBrand(), 0, ',', '.') }}</span>
                    <span class="font-semibold text-gray-950 dark:text-white">belum dibayar</span>
                    <span class="text-sm text-gray-500 dark:text-gray-400">dari total Rp {{ number_format($this->getTotalSeluruhTagihanBrand(), 0, ',', '.') }}</span>
                </p>
            </div>

            {{-- Default yang tampil cuma periode BELUM DIBAYAR (urutan terbaru dulu -- sudah
                 urutan bawaan getRiwayatPembayaran()/orderByDesc('tanggal_mulai'), tidak
                 diubah). Periode yang sudah Lunas disembunyikan ke accordion "Riwayat Lunas"
                 di bawah supaya tabel utama tidak penuh baris yang sudah selesai. --}}
            <div class="overflow-x-auto">
                <table class="riwayat-pembayaran-table">
                    <thead>
                        <tr>
                            <th style="width:2.5rem; text-align:center;">No</th>
                            <th>Periode</th>
                            <th class="number">Total Tagihan</th>
                            <th>Status</th>
                            <th>Tanggal Dibayar</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($riwayatBelumDibayar as $riwayat)
                            <tr wire:key="riwayat-pembayaran-{{ $riwayat->id }}" class="baris-belum-dibayar">
                                <td style="text-align:center;">{{ $loop->iteration }}</td>
                                <td>
                                    {{ \Illuminate\Support\Carbon::parse($riwayat->tanggal_mulai)->locale('id')->translatedFormat('d M Y') }}
                                    &ndash;
                                    {{ \Illuminate\Support\Carbon::parse($riwayat->tanggal_selesai)->locale('id')->translatedFormat('d M Y') }}
                                </td>
                                <td class="number">Rp {{ number_format($riwayat->total_tagihan, 0, ',', '.') }}</td>
                                <td>
                                    <x-filament::badge color="warning">Belum Dibayar</x-filament::badge>
                                </td>
                                <td>-</td>
                                <td>
                                    {{-- Icon button kecil (bukan tombol hijau penuh teks) --
                                         action & konfirmasi yang dipicu SAMA PERSIS
                                         (tandaiLunas($id)), cuma tampilannya diringkas supaya
                                         tabel tidak penuh tombol hijau berulang. Halaman ini
                                         custom Page (bukan Filament\Tables\Table), jadi
                                         padanan Blade-nya x-filament::icon-button -- efeknya
                                         sama dengan ->iconButton() di Filament Tables\Actions\Action. --}}
                                    <x-filament::icon-button
                                        icon="heroicon-o-check-circle"
                                        color="success"
                                        label="Tandai lunas"
                                        tooltip="Tandai lunas"
                                        wire:click="tandaiLunas({{ $riwayat->id }})"
                                        wire:confirm="Tandai tagihan periode ini sebagai lunas?"
                                    />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-gray-500 dark:text-gray-400">
                                    Tidak ada tagihan yang belum dibayar untuk brand ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Accordion "Riwayat Lunas" -- default TERTUTUP (collapsed), diklik untuk
                 expand. Native lewat prop collapsible/collapsed bawaan <x-filament::section>,
                 tidak perlu Alpine/JS custom tambahan. --}}
            <div class="mt-6">
                <x-filament::section collapsible collapsed heading="Riwayat Lunas" :description="$riwayatLunas->count() . ' periode sudah lunas'">
                    <div class="overflow-x-auto">
                        <table class="riwayat-pembayaran-table">
                            <thead>
                                <tr>
                                    <th style="width:2.5rem; text-align:center;">No</th>
                                    <th>Periode</th>
                                    <th class="number">Total Tagihan</th>
                                    <th>Status</th>
                                    <th>Tanggal Dibayar</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($riwayatLunas as $riwayat)
                                    <tr wire:key="riwayat-lunas-{{ $riwayat->id }}">
                                        <td style="text-align:center;">{{ $loop->iteration }}</td>
                                        <td>
                                            {{ \Illuminate\Support\Carbon::parse($riwayat->tanggal_mulai)->locale('id')->translatedFormat('d M Y') }}
                                            &ndash;
                                            {{ \Illuminate\Support\Carbon::parse($riwayat->tanggal_selesai)->locale('id')->translatedFormat('d M Y') }}
                                        </td>
                                        <td class="number">Rp {{ number_format($riwayat->total_tagihan, 0, ',', '.') }}</td>
                                        <td>
                                            <x-filament::badge color="success">Lunas</x-filament::badge>
                                        </td>
                                        <td>
                                            {{ $riwayat->tanggal_dibayar ? \Illuminate\Support\Carbon::parse($riwayat->tanggal_dibayar)->locale('id')->translatedFormat('d M Y') : '-' }}
                                        </td>
                                        <td>
                                            <span class="text-xs text-gray-400 dark:text-gray-500">Sudah lunas</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-gray-500 dark:text-gray-400">
                                            Belum ada periode yang lunas untuk brand ini.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
