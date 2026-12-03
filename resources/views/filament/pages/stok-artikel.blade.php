<x-filament-panels::page>
    {{--
        Catatan: bagian ringkasan total di bawah pakai <style> CSS eksplisit, mengikuti pola yang
        sama seperti di tagihan-brand.blade.php (class utility Tailwind di Blade custom page tidak
        ikut ter-scan bundle CSS Filament yang sudah dikompilasi). {{ $this->table }} di bawahnya
        TIDAK butuh workaround itu -- itu komponen Table asli Filament, jadi stylingnya sudah
        bagian dari bundle CSS Filament yang sama dipakai tabel Resource lain (Artikels, dst).

        PENTING: <style> ini WAJIB di dalam <x-filament-panels::page> (bukan sebagai sibling
        sebelum tag ini) -- Livewire mensyaratkan SATU root element tunggal untuk mekanisme
        morph/hydrate DOM-nya. Menaruh <style> di luar wrapper terbukti (lewat pengujian
        browser sungguhan) merusak hydration SELURUH form: field DatePicker/Select tampil
        kosong walau state Livewire di baliknya sudah benar, tanpa error apapun di console.
    --}}
    <style>
    .stok-artikel-summary-label {
        font-size: 0.875rem;
        color: #6b7280;
        margin: 0 0 0.25rem 0;
    }

    .stok-artikel-summary-value {
        font-size: 1.5rem;
        font-weight: 600;
        margin: 0;
    }

    :root.dark .stok-artikel-summary-label {
        color: #9ca3af;
    }
    </style>

    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    <x-filament::section>
        <p class="stok-artikel-summary-label">Total Sisa Stok (sesuai filter di atas)</p>
        <p class="stok-artikel-summary-value">{{ number_format($this->getTotalSisaStok(), 0, ',', '.') }} pcs</p>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
