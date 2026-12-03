<?php

namespace App\Filament\Resources\TagihanBrandRecords\Pages;

use App\Filament\Resources\TagihanBrandRecords\TagihanBrandRecordResource;
use App\Models\TagihanBrandRecord;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewTagihanBrandRecord extends ViewRecord
{
    protected static string $resource = TagihanBrandRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cetakBatch')
                ->label('Cetak Detail')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (TagihanBrandRecord $record): string => route('tagihan-batch.cetak', $record))
                ->openUrlInNewTab(),
            Action::make('cetakBatchRingkas')
                ->label('Cetak Ringkas')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (TagihanBrandRecord $record): string => route('tagihan-batch.cetak', ['tagihanBrandRecord' => $record, 'tipe' => 'ringkas']))
                ->openUrlInNewTab(),
            EditAction::make(),
        ];
    }
}
