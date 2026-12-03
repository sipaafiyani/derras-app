<?php

namespace App\Filament\Resources\PenyesuaianPotongans\Pages\Concerns;

use Filament\Notifications\Notification;

/**
 * Pola sama persis dengan App\Filament\Resources\PenyesuaianStoks\Pages\Concerns\
 * PeringatanStokMinus -- peringatan (bukan blok) kalau layer stok terkait jadi minus.
 */
trait PeringatanStokPotonganMinus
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
        $variant = $this->record->artikelVariant;
        $jenisLabel = $this->record->jenis_stok === 'hasil_sablon' ? 'Hasil Sablon' : 'Hasil Cutting';
        $sisa = $this->record->jenis_stok === 'hasil_sablon'
            ? $variant->sisa_stok_hasil_sablon
            : $variant->sisa_stok_hasil_cutting;

        if ($sisa < 0) {
            Notification::make()
                ->warning()
                ->title("Stok {$jenisLabel} varian ini jadi minus")
                ->body("Sisa Stok {$jenisLabel} \"{$variant->nama_lengkap}\" sekarang {$sisa} pcs. Pastikan ini memang disengaja.")
                ->persistent()
                ->send();
        }
    }
}
