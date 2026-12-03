<?php

namespace App\Filament\Schemas;

use App\Filament\Forms\Components\AngkaInput;
use App\Models\InvoiceBrandDetail;
use App\Models\PembayaranDetail;
use App\Support\Angka;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Repeater 'details' (pembayaran_details) untuk alokasi Mode Per Item PER-ARTIKEL (alur
 * LAMA, invoice_brand_detail_id) -- dipakai App\Filament\Resources\InvoiceBrands\
 * RelationManagers\PembayaranRelationManager, yang kini READ-ONLY (CreateAction sudah
 * dihapus, lihat dokblok class itu -- invoice tidak lagi bisa dibayar langsung, cuma lewat
 * Tagihan Batch). Kelas ini masih dipertahankan APA ADANYA (BUKAN dihapus) karena
 * form()-nya masih dipanggil dari internal RelationManager tersebut walau tidak ada action
 * yang lagi memicunya (dead but harmless) -- pertimbangan cleanup lebih lanjut di luar
 * scope perbaikan ini.
 *
 * Versi BATCH-nya (alokasi per-INVOICE dalam TagihanBrandRecord) ada di
 * App\Filament\Schemas\PembayaranDetailBatchRepeater, sekarang menjadi SATU-SATUNYA jalur
 * pembuatan Pembayaran baru di seluruh aplikasi.
 */
class PembayaranDetailRepeater
{
    /**
     * @param  int|Closure|null  $invoiceBrandId  ID InvoiceBrand TETAP (dipakai
     *         PembayaranRelationManager, sudah pasti dari owner record) ATAU Closure yang
     *         menerima Get untuk resolve ID secara reaktif dari field lain di form yang
     *         sama.
     *
     *         PENTING kalau pakai bentuk Closure: $get di dalamnya SUDAH di-scope ke level
     *         item Repeater ini (closure-nya dipanggil dari options() milik Select DI
     *         DALAM Repeater), bukan ke level form utama. Kalau field yang mau dibaca ada
     *         DI LUAR Repeater ini, WAJIB pakai path relatif '../../namaField' (naik 2
     *         level: keluar dari item, lalu keluar dari komponen Repeater-nya) -- bukan
     *         $get('namaField') polos, yang cuma nyari sibling DI DALAM item repeater yang
     *         sama dan akan selalu balik null.
     */
    public static function make(int|Closure|null $invoiceBrandId = null): Repeater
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
                Select::make('invoice_brand_detail_id')
                    ->label('Item Tagihan')
                    ->options(function (Get $get) use ($invoiceBrandId): array {
                        $resolvedId = $invoiceBrandId instanceof Closure ? $invoiceBrandId($get) : $invoiceBrandId;

                        if (! $resolvedId) {
                            return [];
                        }

                        return InvoiceBrandDetail::query()
                            ->where('invoice_brand_id', $resolvedId)
                            ->with('artikelVariant.artikel')
                            ->get()
                            // Cuma baris yang masih ada sisa qty belum dibayar yang boleh
                            // dipilih di sini -- baris yang sudah lunas tidak relevan lagi.
                            ->filter(fn (InvoiceBrandDetail $detail): bool => $detail->sisa_qty > 0)
                            ->mapWithKeys(fn (InvoiceBrandDetail $detail): array => [
                                $detail->id => "{$detail->artikelVariant->nama_lengkap} (sisa: {$detail->sisa_qty} pcs)",
                            ])
                            ->all();
                    })
                    ->searchable()
                    ->preload()
                    ->live()
                    ->required()
                    ->helperText(function (Get $get): ?string {
                        $detail = InvoiceBrandDetail::find($get('invoice_brand_detail_id'));

                        return $detail ? "Sisa: {$detail->sisa_qty} pcs" : null;
                    })
                    ->afterStateUpdated(fn (Set $set) => $set('qty_dibayar', null)),
                AngkaInput::make('qty_dibayar')
                    ->label('Qty Dibayar')
                    ->minValue(1)
                    ->required()
                    ->live(onBlur: true)
                    // SENGAJA TIDAK pakai ->maxValue() di sini walaupun batas atasnya
                    // ("sisa qty") sudah bisa dihitung -- ->maxValue() menambah rule "max:X"
                    // bawaan Laravel yang pesannya generik ("must not be greater than X"),
                    // dan itu terbukti MENUTUPI pesan custom dari ->rule() di bawah (dua
                    // rule sama-sama gagal untuk field yang sama, tapi Filament cuma
                    // menampilkan SATU pesan error per field -- ternyata yang dari
                    // ->maxValue() yang menang). Cukup satu sumber kebenaran (->rule() di
                    // bawah, reuse PembayaranDetail::alasanTidakBisaDisimpan()) supaya user
                    // selalu lihat pesan yang jelas & informatif (sebut nama artikel + sisa
                    // qty persis), bukan pesan generik yang cuma bilang angka maksimalnya.
                    // Validasi sebenarnya (sumber kebenaran) tetap dobel-lapis: ->rule() di
                    // bawah (server, sebelum record dibuat) + PembayaranDetail::booted()
                    // (backup terakhir, jaga-jaga kalau ada jalur lain di luar form ini).
                    ->rule(function (Get $get) {
                        return function (string $attribute, $value, Closure $fail) use ($get) {
                            $detail = InvoiceBrandDetail::find($get('invoice_brand_detail_id'));

                            if (! $detail) {
                                return;
                            }

                            $alasan = PembayaranDetail::alasanTidakBisaDisimpan($detail, (int) Angka::parse($value));

                            if ($alasan !== null) {
                                $fail($alasan);
                            }
                        };
                    })
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $detail = InvoiceBrandDetail::find($get('invoice_brand_detail_id'));
                        $qty = (float) (Angka::parse($get('qty_dibayar')) ?? 0);
                        $set('nominal_dibayar', Angka::format($detail ? $qty * (float) $detail->harga_satuan : 0));
                    }),
                AngkaInput::rupiah('nominal_dibayar')
                    ->label('Nominal Dibayar')
                    ->disabled()
                    // Bukan kolom yang boleh diisi manual -- nilai SEBENARNYA selalu
                    // dihitung ulang di PembayaranDetail::booted() (model event 'creating'),
                    // jadi tidak perlu ikut dikirim ke server (live calc di sini murni
                    // preview visual untuk user).
                    ->dehydrated(false)
                    ->columnSpanFull(),
            ]);
    }
}
