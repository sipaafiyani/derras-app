<?php

namespace App\Filament\Resources\StokOpnames\Pages;

use App\Filament\Resources\StokOpnames\StokOpnameResource;
use App\Models\StokOpname;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditStokOpname extends EditRecord
{
    protected static string $resource = StokOpnameResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->generateDetailAction(),
            $this->selesaikanAction(),
            $this->batalkanAction(),
            $this->cetakAction(),
            DeleteAction::make()
                ->before(function (DeleteAction $action, StokOpname $record) {
                    if ($alasan = $record->alasanTidakBisaDihapus()) {
                        Notification::make()
                            ->title('Tidak bisa menghapus opname')
                            ->body($alasan)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }

    private function generateDetailAction(): Action
    {
        return Action::make('generateDetail')
            ->label('Generate Detail')
            ->icon(Heroicon::OutlinedRectangleStack)
            ->color('gray')
            ->visible(fn (): bool => ! $this->record->sudah_selesai)
            ->requiresConfirmation()
            ->modalHeading('Generate baris detail')
            ->modalDescription(fn (): string => $this->record->brand_id
                ? 'Menambahkan baris untuk semua varian milik brand terpilih yang belum ada di daftar.'
                : 'Menambahkan baris untuk SEMUA varian artikel yang belum ada di daftar.')
            ->action(function (): void {
                $ditambah = $this->record->generateDetail();

                Notification::make()
                    ->success()
                    ->title($ditambah > 0 ? "{$ditambah} baris ditambahkan" : 'Tidak ada baris baru')
                    ->body($ditambah > 0 ? 'Silakan isi kolom "Stok Fisik" pada tabel di bawah.' : 'Semua varian yang relevan sudah ada di daftar.')
                    ->send();

                $this->redirect(StokOpnameResource::getUrl('edit', ['record' => $this->record]));
            });
    }

    private function selesaikanAction(): Action
    {
        return Action::make('selesaikan')
            ->label('Selesaikan Opname')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (): bool => ! $this->record->sudah_selesai)
            ->requiresConfirmation()
            ->modalHeading('Selesaikan opname')
            ->modalDescription(
                'Stok sistem akan di-snapshot ulang saat ini, lalu tiap baris yang stok fisiknya terisi & '
                . 'berbeda dari sistem akan otomatis membuat penyesuaian stok kategori "Koreksi Opname". '
                . 'Baris yang stok fisiknya kosong dilewati.'
            )
            ->modalSubmitActionLabel('Ya, selesaikan')
            ->action(function (): void {
                $belumDihitung = $this->record->details()->whereNull('stok_fisik')->count();

                if ($this->record->details()->whereNotNull('stok_fisik')->doesntExist()) {
                    Notification::make()
                        ->warning()
                        ->title('Belum ada yang dihitung')
                        ->body('Isi minimal satu "Stok Fisik" sebelum menyelesaikan opname.')
                        ->send();

                    return;
                }

                $hasil = $this->record->selesaikan();

                Notification::make()
                    ->success()
                    ->title('Opname selesai')
                    ->body(
                        "{$hasil['disesuaikan']} varian disesuaikan (masuk +{$hasil['total_masuk']} pcs, keluar −{$hasil['total_keluar']} pcs)."
                        . ($belumDihitung > 0 ? " {$belumDihitung} baris dilewati karena stok fisik kosong." : '')
                    )
                    ->send();

                $this->redirect(StokOpnameResource::getUrl('edit', ['record' => $this->record]));
            });
    }

    private function batalkanAction(): Action
    {
        return Action::make('batalkan')
            ->label('Batalkan Opname')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('danger')
            ->visible(fn (): bool => $this->record->sudah_selesai)
            ->requiresConfirmation()
            ->modalHeading('Batalkan opname')
            ->modalDescription('Semua penyesuaian stok "Koreksi Opname" dari sesi ini akan dihapus dan status kembali ke draft. Stok kembali seperti sebelum finalisasi.')
            ->modalSubmitActionLabel('Ya, batalkan')
            ->action(function (): void {
                $this->record->batalkan();

                Notification::make()
                    ->success()
                    ->title('Opname dibatalkan')
                    ->body('Penyesuaian dihapus, status kembali draft.')
                    ->send();

                $this->redirect(StokOpnameResource::getUrl('edit', ['record' => $this->record]));
            });
    }

    private function cetakAction(): Action
    {
        return Action::make('cetak')
            ->label('Cetak Berita Acara')
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->visible(fn (): bool => $this->record->details()->exists())
            ->url(fn (): string => route('laporan.stok-opname.cetak', $this->record))
            ->openUrlInNewTab();
    }
}
