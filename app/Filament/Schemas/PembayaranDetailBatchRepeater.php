<?php

namespace App\Filament\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use App\Models\InvoiceBrand;
use App\Models\Pembayaran;
use App\Models\PembayaranDetail;
use App\Models\TagihanBrandRecord;
use App\Support\Angka;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Versi BATCH dari App\Filament\Schemas\PembayaranDetailRepeater -- dipakai Pembayaran yang
 * menyasar TagihanBrandRecord (tagihan_brand_id, alur BARU) untuk Mode Per Item, alokasinya
 * per-INVOICE (nominal langsung ke 1 invoice dalam batch), BUKAN per-artikel seperti
 * PembayaranDetailRepeater biasa. Setiap baris di sini membuat 1 PembayaranDetail dengan
 * invoice_brand_id terisi (invoice_brand_detail_id tetap null) -- lihat
 * App\Models\PembayaranDetail::booted() cabang "Alur BARU".
 *
 * Dipakai di:
 * - App\Filament\Resources\TagihanBrandRecords\RelationManagers\PembayaranRelationManager
 *   (tagihan_brand_id sudah pasti tetap, dari owner record)
 */
class PembayaranDetailBatchRepeater
{
    /**
     * @param  int|Closure|null  $tagihanBrandId  ID TagihanBrandRecord TETAP (dipakai
     *         PembayaranRelationManager, sudah pasti dari owner record) ATAU Closure yang
     *         menerima Get untuk resolve ID secara reaktif dari field lain di form yang
     *         sama.
     *
     *         PENTING kalau pakai bentuk Closure: $get di dalamnya SUDAH di-scope ke level
     *         item Repeater ini -- persis catatan yang sama di PembayaranDetailRepeater,
     *         lihat dokblok lengkap di sana.
     */
    public static function make(int|Closure|null $tagihanBrandId = null): Repeater
    {
        return Repeater::make('details')
            ->relationship('details')
            ->label('Alokasi per Invoice')
            ->addActionLabel('Tambah alokasi')
            ->minItems(1)
            ->defaultItems(1)
            ->columns(2)
            ->columnSpanFull()
            ->schema([
                Select::make('invoice_brand_id')
                    ->label('Invoice')
                    ->options(function (Get $get, ?PembayaranDetail $record) use ($tagihanBrandId): array {
                        $resolvedId = $tagihanBrandId instanceof Closure ? $tagihanBrandId($get) : $tagihanBrandId;

                        if (! $resolvedId) {
                            return [];
                        }

                        $tagihanBrand = TagihanBrandRecord::find($resolvedId);

                        if (! $tagihanBrand) {
                            return [];
                        }

                        return $tagihanBrand->invoices()
                            ->get()
                            ->map(function (InvoiceBrand $invoice) use ($record): array {
                                $sisa = $invoice->sisa_tagihan;

                                // Sama seperti pola $abaikanId di InvoiceBrandDetail/
                                // PembayaranDetail::alasanTidakBisaDisimpan() -- baris yang
                                // SEDANG di-edit ikut dikembalikan dulu ke sisa invoice yang
                                // dipilihnya sendiri, supaya opsi itu tidak hilang dari
                                // daftar saat Edit.
                                if ($record?->invoice_brand_id === $invoice->id) {
                                    $sisa += $record->nominal_dibayar;
                                }

                                return ['invoice' => $invoice, 'sisa' => $sisa];
                            })
                            // Cuma invoice yang masih ada sisa tagihan yang boleh dipilih --
                            // invoice yang sudah lunas tidak relevan lagi di sini.
                            ->filter(fn (array $row): bool => $row['sisa'] > 0)
                            ->mapWithKeys(fn (array $row): array => [
                                $row['invoice']->id => "{$row['invoice']->nomor_tagihan} (sisa: Rp "
                                    . number_format($row['sisa'], 0, ',', '.') . ')',
                            ])
                            ->all();
                    })
                    ->searchable()
                    ->preload()
                    ->live()
                    ->required()
                    ->helperText(function (Get $get, ?PembayaranDetail $record): ?string {
                        $invoice = InvoiceBrand::find($get('invoice_brand_id'));

                        if (! $invoice) {
                            return null;
                        }

                        $sisa = $invoice->sisa_tagihan;

                        if ($record?->invoice_brand_id === $invoice->id) {
                            $sisa += $record->nominal_dibayar;
                        }

                        return 'Sisa tagihan invoice ini: Rp ' . number_format($sisa, 0, ',', '.');
                    }),
                AngkaInput::rupiah('nominal_dibayar')
                    ->label('Nominal Dibayar')
                    ->required()
                    ->live(onBlur: true)
                    // SENGAJA TIDAK pakai ->maxValue() -- pola sama persis dengan
                    // PembayaranDetailRepeater (lihat dokblok lengkap di sana kenapa
                    // ->maxValue() bisa menutupi pesan custom ->rule() di bawah).
                    ->rule(function (Get $get, ?PembayaranDetail $record) {
                        return function (string $attribute, $value, Closure $fail) use ($get, $record) {
                            $invoice = InvoiceBrand::find($get('invoice_brand_id'));

                            if (! $invoice) {
                                return;
                            }

                            // Reuse Pembayaran::alasanTidakBisaDisimpanNominal() -- sumber
                            // kebenaran yang SAMA dipakai validasi overpayment Mode Nominal
                            // tingkat invoice tunggal, karena bentuk pengecekannya identik
                            // ("nominal vs sisa_tagihan invoice ini"), cuma bedanya di sini
                            // dipanggil per BARIS Repeater alih-alih 1x per Pembayaran.
                            // $abaikanId-nya method itu menyasar tabel 'pembayarans' (mode
                            // nominal), bukan 'pembayaran_details' -- tidak relevan di sini,
                            // jadi dibiarkan default null (pengecualian baris-sendiri-saat-
                            // edit sudah ditangani terpisah lewat options()/helperText() di
                            // atas, lewat sisa yang dikembalikan).
                            $alasan = Pembayaran::alasanTidakBisaDisimpanNominal($invoice, (float) Angka::parse($value));

                            if ($alasan !== null) {
                                $fail($alasan);
                            }
                        };
                    }),
            ]);
    }
}
