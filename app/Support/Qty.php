<?php

namespace App\Support;

use Closure;

/**
 * Helper qty desimal (sembako: 1,25 kg).
 *
 * - Disimpan di database sebagai decimal(12,3) (presisi sampai gram).
 * - Tampil memakai format Indonesia: koma = desimal, titik = ribuan (2,000 -> "2", 1,250 -> "1,25").
 * - Jangan membandingkan pecahan dengan == ; pakai Qty::eq() / Qty::gte() / Qty::lte().
 */
class Qty
{
    public const SCALE = 3;

    /** Toleransi pembulatan: setengah dari satuan terkecil (0,001). */
    public const EPSILON = 0.0005;

    /** Kelipatan tombol +/- di kasir untuk produk desimal. */
    public const KASIR_STEP = 0.25;

    /** Satuan yang dianggap desimal (dipakai untuk mengisi otomatis penanda produk). */
    public const DECIMAL_UNITS = ['kg', 'kilo', 'kilogram', 'gram', 'gr', 'g', 'liter', 'ltr', 'l', 'ml', 'mililiter'];

    public static function isDecimalUnit(?string $satuan): bool
    {
        return in_array(mb_strtolower(trim((string) $satuan)), self::DECIMAL_UNITS, true);
    }

    /** Bulatkan ke 3 desimal (hilangkan sisa floating point, mis. 0.1+0.2). */
    public static function normalize($value): float
    {
        return round((float) $value, self::SCALE);
    }

    /**
     * Tampilkan qty: 2 -> "2", 1.25 -> "1,25", 1234.5 -> "1.234,5". Null/'' -> "0".
     */
    public static function format($value, int $maxDecimals = self::SCALE): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        $number = round((float) $value, $maxDecimals);
        $text = number_format($number, $maxDecimals, ',', '.');

        if (str_contains($text, ',')) {
            $text = rtrim(rtrim($text, '0'), ',');
        }

        return $text === '-0' ? '0' : $text;
    }

    /**
     * Baca input qty dari user. Koma = desimal ("1,25"). Titik tunggal juga dianggap desimal
     * ("1.25", kiriman <input type=number>); kalau ada koma DAN titik, titik = ribuan ("1.234,5").
     * Mengembalikan null kalau bukan angka. Hasil dibulatkan 3 desimal.
     */
    public static function parse($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return self::normalize($value);
        }

        $text = preg_replace('/\s+/', '', (string) $value);
        $negative = str_starts_with($text, '-');
        $text = preg_replace('/[^\d,.]/', '', $text);

        if (str_contains($text, ',')) {
            $text = str_replace('.', '', $text);
            $text = str_replace(',', '.', $text);
        }

        if ($text === '' || ! is_numeric($text)) {
            return null;
        }

        $number = self::normalize($text);

        return $negative ? -$number : $number;
    }

    public static function isWhole($value): bool
    {
        $number = (float) $value;

        return abs($number - round($number)) < self::EPSILON;
    }

    /** Lebih dari 3 angka di belakang koma? (mis. 1,2345) */
    public static function hasTooManyDecimals($value): bool
    {
        $number = (float) $value;

        return abs($number - round($number, self::SCALE)) > 1e-9;
    }

    public static function eq($a, $b): bool
    {
        return abs((float) $a - (float) $b) < self::EPSILON;
    }

    /** $a >= $b (dengan toleransi). */
    public static function gte($a, $b): bool
    {
        return (float) $a + self::EPSILON >= (float) $b;
    }

    /** $a <= $b (dengan toleransi). */
    public static function lte($a, $b): bool
    {
        return (float) $a - self::EPSILON <= (float) $b;
    }

    /**
     * Nilai untuk atribut value pada <input type="number"> dan JS: titik desimal, tanpa pemisah ribuan,
     * tanpa nol di belakang (5.000 -> "5", 1.250 -> "1.25"). Null/'' -> "0".
     */
    public static function plain($value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        $text = number_format(round((float) $value, self::SCALE), self::SCALE, '.', '');
        $text = rtrim(rtrim($text, '0'), '.');

        return ($text === '' || $text === '-0') ? '0' : $text;
    }

    /** Bulatkan rupiah sekali di akhir baris: harga x qty (tidak dibulatkan di langkah sebelumnya). */
    public static function money($qty, $price): int
    {
        return (int) round((float) $qty * (float) $price);
    }

    /** Qty dari input user: koma/titik diterima; untuk produk bulat dibulatkan ke bilangan bulat. */
    public static function forProduct($value, bool $allowDecimal): float
    {
        $number = self::parse($value) ?? 0.0;

        return $allowDecimal ? $number : (float) round($number);
    }

    /** Langkah tombol +/- : 0,25 untuk produk desimal, 1 untuk produk bulat. */
    public static function step(bool $allowDecimal): float
    {
        return $allowDecimal ? self::KASIR_STEP : 1.0;
    }

    /** Nilai atribut HTML step untuk <input type="number">. */
    public static function inputStep(bool $allowDecimal): string
    {
        return $allowDecimal ? '0.001' : '1';
    }

    /**
     * Aturan validasi (closure, jalan di semua versi Laravel):
     *   'qty' => ['required', Qty::rule($product->allowsDecimalQty())]
     * Bulat untuk produk non-desimal; maksimal 3 angka di belakang koma untuk produk desimal.
     * Batas minimum (min:...) tetap dipasang terpisah di rules masing-masing form.
     */
    public static function rule(bool $allowDecimal, string $label = 'Qty'): Closure
    {
        return function ($attribute, $value, $fail) use ($allowDecimal, $label) {
            $number = self::parse($value);

            if ($number === null) {
                $fail("{$label} harus berupa angka.");

                return;
            }

            if (! $allowDecimal && ! self::isWhole($number)) {
                $fail("{$label} harus bilangan bulat untuk produk ini (produk ini tidak boleh qty desimal).");

                return;
            }

            if ($allowDecimal && self::hasTooManyDecimals($number)) {
                $fail("{$label} maksimal 3 angka di belakang koma.");
            }
        };
    }
}