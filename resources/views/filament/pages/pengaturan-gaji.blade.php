<x-filament-panels::page>
    <x-filament::section>
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Tandai pegawai sebagai <strong>Harian</strong> dan isi <strong>Gaji Mingguan</strong>-nya di sini
            supaya pegawai tersebut muncul di halaman Absensi Harian. Pegawai dengan tipe
            <strong>Borongan</strong> tidak terpengaruh sama sekali -- gajinya tetap dihitung dari
            Produksi Harian seperti biasa.
        </p>
    </x-filament::section>

    <x-filament::tabs label="Tipe Pegawai">
        <x-filament::tabs.item
            :active="$tipeAktif === 'harian'"
            wire:click="pilihTab('harian')"
        >
            Pegawai Harian
        </x-filament::tabs.item>
        <x-filament::tabs.item
            :active="$tipeAktif === 'borongan'"
            wire:click="pilihTab('borongan')"
        >
            Penjahit (Borongan)
        </x-filament::tabs.item>
    </x-filament::tabs>

    {{ $this->table }}
</x-filament-panels::page>
