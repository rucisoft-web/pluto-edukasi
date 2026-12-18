<?php

namespace App\Support;

/**
 * Aritmetika uang tanpa floating point (Bab 8: gunakan DECIMAL).
 * Nilai dihitung dalam sen (integer 64-bit) lalu dikembalikan sebagai string "123.45".
 */
class Money
{
    public static function cents($v): int
    {
        if (is_int($v)) {
            return $v * 100;
        }
        $s = trim((string) $v);
        if ($s === '' || $s === null) {
            return 0;
        }
        $neg = str_starts_with($s, '-');
        $s = ltrim($s, '-+');
        if (! preg_match('/^\d+(\.\d+)?$/', $s)) {
            throw new \InvalidArgumentException('Nilai uang tidak valid: '.$v);
        }
        [$int, $frac] = array_pad(explode('.', $s, 2), 2, '');
        $frac = substr(str_pad($frac, 3, '0'), 0, 3);
        $c = intdiv((int) $int * 1000 + (int) $frac + 5, 10); // pembulatan setengah ke atas
        return $neg ? -$c : $c;
    }

    public static function str(int $cents): string
    {
        $neg = $cents < 0;
        $c = abs($cents);
        return ($neg ? '-' : '').intdiv($c, 100).'.'.str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);
    }

    /** qty (boleh desimal 2 angka) × tarif → sen. */
    public static function mul($qty, $priceCents): int
    {
        $q = self::cents($qty); // qty × 100
        return intdiv($q * $priceCents + 50, 100);
    }

    /** Persentase (mis. pajak 11.00) dari sen. */
    public static function pct(int $cents, $rate): int
    {
        $r = self::cents($rate); // rate × 100
        return intdiv($cents * $r + 5000, 10000);
    }

    public static function idr($v): string
    {
        $c = is_int($v) ? $v : self::cents($v);
        return 'Rp'.number_format(intdiv($c, 100), 0, ',', '.').($c % 100 ? ','.str_pad((string) abs($c % 100), 2, '0', STR_PAD_LEFT) : '');
    }
}
