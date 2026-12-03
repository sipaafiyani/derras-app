<?php

namespace App\Filament\Resources\PenyesuaianStoks\Pages\Concerns;

use Filament\Notifications\Notification;

/**
 * Setelah simpan penyesuaian, kalau sisa stok varian jadi minus, tampilkan PERINGATAN
 * (bukan blok) -- koreksi opname / pencatatan mundur kadang memang bikin angka minus
 * sesaat, jadi tidak dilarang, cuma diberi tahu.
 */
trait PeringatanStokMinus
{
    protected function afterCreate(): void
    {
        $this->peringatkanKalauMinus();
    }

    protected function afterSave(): void
    {
        $this->peringatkanKalauMinus();
    }

    private function peringatkanKalauMinus(): void
    {
        $sisa = $this->record->artikelVariant->sisa_stok;

        if ($sisa < 0) {
            Notification::make()
                ->warning()
                ->title('Sisa stok varian ini jadi minus')
                ->body('Sisa stok "' . $this->record->artikelVariant->nama_lengkap . '" sekarang ' . $sisa . ' pcs. Pastikan ini memang disengaja.')
                ->persistent()
                ->send();
        }
    }
}
