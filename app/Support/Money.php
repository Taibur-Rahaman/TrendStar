<?php

namespace App\Support;

/** Display helper. Uses the ISO code ("BDT 8,000") so screens stay English-only. */
final class Money
{
    public static function format(int $minor, string $currency = 'BDT', bool $withCode = true): string
    {
        $major = $minor / 100;
        $decimals = fmod($major, 1.0) === 0.0 ? 0 : 2;
        $value = number_format($major, $decimals);

        return $withCode ? "{$currency} {$value}" : $value;
    }

    /** "BDT 15–25K" style range used on campaign cards. */
    public static function range(int $minMinor, int $maxMinor, string $currency = 'BDT'): string
    {
        $short = fn (int $minor) => $minor >= 100000 ? rtrim(rtrim(number_format($minor / 100000, 1), '0'), '.').'K' : number_format($minor / 100);

        if ($minMinor === $maxMinor) {
            return self::format($minMinor, $currency);
        }

        $min = $short($minMinor);
        $max = $short($maxMinor);
        if (str_ends_with($min, 'K') && str_ends_with($max, 'K')) {
            $min = substr($min, 0, -1);
        }

        return "{$currency} {$min}–{$max}";
    }

    public static function compact(int $n): string
    {
        return match (true) {
            $n >= 1_000_000 => rtrim(rtrim(number_format($n / 1_000_000, 1), '0'), '.').'M',
            $n >= 1_000 => rtrim(rtrim(number_format($n / 1_000, 1), '0'), '.').'K',
            default => (string) $n,
        };
    }
}
