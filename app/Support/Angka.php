<?php

namespace App\Support;

/**
 * Helper format angka lokal Indonesia: titik (.) sebagai pemisah ribuan, koma (,)
 * sebagai pemisah desimal.
 *
 * Dipakai bareng oleh:
 * - App\Filament\Forms\Components\AngkaInput -- format ribuan HANYA di tampilan input,
 *   nilai yang disimpan selalu angka mentah (lihat format()/parse()).
 * - Kolom tabel / infolist / Placeholder / widget -- supaya tampilan angka & rupiah
 *   konsisten satu format di seluruh panel.
 *
 * Aturan penting: parse() adalah kebalikan format() untuk input LOKAL (string dari
 * user / dari mask tampilan). Untuk nilai yang datang langsung dari database (mis.
 * kolom decimal "1000000.00") gunakan format() -- ia memperlakukan argumennya sebagai
 * angka apa adanya (is_numeric), bukan string ber-locale.
 */
class Angka
{
    /**
     * Ubah angka (mentah, mis. int/float/'1000000.00') jadi string ber-locale ID untuk
     * TAMPILAN, mis. 1000000 -> "1.000.000", 1234.5 -> "1.234,5".
     *
     * Nol desimal di belakang dibuang: 1000.00 -> "1.000" (bukan "1.000,00"), tapi
     * 1000.5 tetap "1.000,5". Batas desimal maksimum diatur lewat $desimalMaks.
     */
    public static function format(mixed $value, int $desimalMaks = 0): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            // Bukan angka valid -- kembalikan apa adanya kalau scalar, biar tidak "menelan"
            // input user yang belum selesai diketik.
            return is_scalar($value) ? (string) $value : null;
        }

        $number = (float) $value;

        $desimal = 0;

        if ($desimalMaks > 0) {
            $terpotong = rtrim(rtrim(number_format($number, $desimalMaks, '.', ''), '0'), '.');
            $posisiTitik = strpos($terpotong, '.');
            $desimal = $posisiTitik === false ? 0 : strlen($terpotong) - $posisiTitik - 1;
        }

        return number_format($number, $desimal, ',', '.');
    }

    /**
     * Sama seperti format() tapi diawali "Rp " -- untuk kolom/entry nilai uang.
     */
    public static function rupiah(mixed $value, int $desimalMaks = 0): ?string
    {
        $formatted = self::format($value, $desimalMaks);

        return $formatted === null ? null : 'Rp ' . $formatted;
    }

    /**
     * Kebalikan format(): ubah string ber-locale ID dari tampilan/mask ("1.000.000",
     * "1.234,5") kembali jadi angka mentah untuk disimpan / dihitung.
     *
     * - int/float diteruskan apa adanya (sudah mentah).
     * - Titik dianggap pemisah ribuan (dibuang), koma dianggap pemisah desimal.
     * - String kosong / bukan angka -> null.
     */
    public static function parse(mixed $value): int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $bersih = str_replace([' ', '.'], '', trim($value));
        $bersih = str_replace(',', '.', $bersih);

        if ($bersih === '' || ! is_numeric($bersih)) {
            return null;
        }

        return str_contains($bersih, '.') ? (float) $bersih : (int) $bersih;
    }
}
