<?php

namespace App\Filament\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use App\Models\InvoiceVendorDetail;
use App\Models\PembayaranVendorDetail;
use App\Support\Angka;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Repeater 'details' (pembayaran_vendor_details) untuk alokasi Mode Per Item -- dipakai
 * App\Filament\Resources\InvoiceVendors\RelationManagers\PembayaranVendorRelationManager.
 * Paralel App\Filament\Schemas\PembayaranDetailRepeater (brand), disederhanakan karena
 * PembayaranVendor cuma punya SATU target (invoice_vendor_id, tidak ada varian batch).
 */
class PembayaranVendorDetailRepeater
{
    /**
     * @param  int|Closure|null  $invoiceVendorId  ID InvoiceVendor TETAP (dari owner record
     *         RelationManager) ATAU Closure yang menerima Get untuk resolve ID secara
     *         reaktif. Lihat catatan lengkap soal path relatif '../../' di dokblok
     *         PembayaranDetailRepeater::make() -- pola yang sama berlaku di sini.
     */
    public static function make(int|Closure|null $invoiceVendorId = null): Repeater
    {
        return Repeater::make('details')
            ->relationship('details')
            ->label('Alokasi Pembayaran')
            ->addActionLabel('Tambah alokasi')
            ->minItems(1)
            ->defaultItems(1)
            ->itemLabel(fn (?int $index): string => 'Alokasi #' . (($index ?? 0) + 1))
            ->columns(2)
            ->columnSpanFull()
            ->schema([
                Select::make('invoice_vendor_detail_id')
                    ->label('Item Tagihan')
                    ->options(function (Get $get) use ($invoiceVendorId): array {
                        $resolvedId = $invoiceVendorId instanceof Closure ? $invoiceVendorId($get) : $invoiceVendorId;

                        if (! $resolvedId) {
                            return [];
                        }

                        return InvoiceVendorDetail::query()
                            ->where('invoice_vendor_id', $resolvedId)
                            ->with('artikelVariant.artikel')
                            ->get()
                            ->filter(fn (InvoiceVendorDetail $detail): bool => $detail->sisa_qty > 0)
                            ->mapWithKeys(fn (InvoiceVendorDetail $detail): array => [
                                $detail->id => "{$detail->artikelVariant->nama_lengkap} (sisa: {$detail->sisa_qty} pcs)",
                            ])
                            ->all();
                    })
                    ->searchable()
                    ->preload()
                    ->live()
                    ->required()
                    ->helperText(function (Get $get): ?string {
                        $detail = InvoiceVendorDetail::find($get('invoice_vendor_detail_id'));

                        return $detail ? "Sisa: {$detail->sisa_qty} pcs" : null;
                    })
                    ->afterStateUpdated(fn (Set $set) => $set('qty', null)),
                AngkaInput::make('qty')
                    ->label('Qty Dibayar')
                    ->minValue(1)
                    ->required()
                    ->live(onBlur: true)
                    // SENGAJA TIDAK pakai ->maxValue() -- lihat catatan lengkap kenapa di
                    // PembayaranDetailRepeater::make(), alasan yang sama berlaku di sini.
                    ->rule(function (Get $get) {
                        return function (string $attribute, $value, Closure $fail) use ($get) {
                            $detail = InvoiceVendorDetail::find($get('invoice_vendor_detail_id'));

                            if (! $detail) {
                                return;
                            }

                            $alasan = PembayaranVendorDetail::alasanTidakBisaDisimpan($detail, (int) Angka::parse($value));

                            if ($alasan !== null) {
                                $fail($alasan);
                            }
                        };
                    })
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $detail = InvoiceVendorDetail::find($get('invoice_vendor_detail_id'));
                        $qty = (float) (Angka::parse($get('qty')) ?? 0);
                        $set('nominal_preview', Angka::format($detail ? $qty * (float) $detail->harga_satuan : 0));
                    }),
                AngkaInput::rupiah('nominal_preview')
                    ->label('Nominal Dibayar')
                    ->disabled()
                    // Placeholder visual saja -- nilai SEBENARNYA selalu dihitung ulang di
                    // PembayaranVendorDetail::booted() (kolom asli 'nominal'), tidak
                    // dikirim ke server sama sekali (nama field beda sengaja: 'nominal_preview'
                    // BUKAN 'nominal', supaya tidak bentrok dengan kolom asli kalau
                    // dehydrated() lupa di-false-kan suatu saat).
                    ->dehydrated(false)
                    ->columnSpanFull(),
            ]);
    }
}
