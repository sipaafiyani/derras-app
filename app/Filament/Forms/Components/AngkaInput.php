<?php

namespace App\Filament\Forms\Components;

use App\Support\Angka;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;

/**
 * Factory TextInput angka dengan pemisah ribuan titik (locale ID) HANYA di tampilan.
 *
 * Kontrak:
 * - Saat diketik, mask `$money` (plugin Alpine bawaan Livewire) memformat live:
 *   "1250000" -> "1.250.000". Untuk field desimal, koma jadi pemisah desimal.
 * - Saat form dibuka (Edit), nilai mentah dari DB diformat dulu lewat formatStateUsing
 *   sebelum mask memprosesnya (mask sendiri tidak paham "1250000.00" dari kolom decimal).
 * - Saat disimpan, nilai SELALU dikembalikan ke angka mentah tanpa titik
 *   (dehydrateStateUsing -> Angka::parse). Jadi yang masuk DB tidak pernah ikut
 *   terformat -- persis permintaan "hanya saat di tampilan saja".
 * - TIDAK memakai ->numeric()/->stripCharacters() -- keduanya meng-cast/strip nilai saat
 *   HYDRATE juga, sehingga "1250000.00" dari kolom decimal jadi korup. Validasi "harus
 *   angka" tetap ada lewat ->rule() bawaan di sini.
 *
 * Catatan untuk pemanggil:
 * - Closure ->afterStateUpdated()/->rule()/Placeholder yang MEMBACA nilai field ini via
 *   $get() atau menerima $value akan dapat string ber-format ("1.000.000"), jadi bungkus
 *   dengan Angka::parse() sebelum dihitung -- JANGAN (float) langsung
 *   ((float) "1.000" = 1.0 di PHP).
 */
class AngkaInput
{
    /**
     * @param  int  $desimalMaks  digit desimal maksimum yang boleh ditampilkan/diketik
     *                             (0 = bilangan bulat, mis. rupiah & qty pcs).
     */
    public static function make(string $name, int $desimalMaks = 0): TextInput
    {
        return TextInput::make($name)
            ->mask(RawJs::make(sprintf("\$money(\$input, ',', '.', %d)", $desimalMaks)))
            ->formatStateUsing(fn ($state) => Angka::format($state, $desimalMaks))
            ->dehydrateStateUsing(fn ($state) => Angka::parse($state))
            ->rule(static fn (): Closure => static function (string $attribute, $value, Closure $fail): void {
                if (filled($value) && Angka::parse($value) === null) {
                    $fail('Isian harus berupa angka.');
                }
            })
            ->extraInputAttributes(['inputmode' => $desimalMaks > 0 ? 'decimal' : 'numeric']);
    }

    /**
     * Sama seperti make() tapi sudah dengan prefix "Rp" -- untuk field nilai uang.
     */
    public static function rupiah(string $name, int $desimalMaks = 0): TextInput
    {
        return self::make($name, $desimalMaks)->prefix('Rp');
    }
}
