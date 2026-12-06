<?php

namespace App\Support;

/**
 * Normalises phone numbers to E.164 so "01712-345678", "8801712345678" and
 * "+880 1712 345678" all match the same account. Bangladeshi local numbers
 * are expanded to +880; other countries must be entered with their + prefix.
 */
final class Phone
{
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $hasPlus = str_starts_with(trim($input), '+');
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if ($digits === '') {
            return null;
        }

        // Bangladesh local mobile format: 01XXXXXXXXX (11 digits)
        if (! $hasPlus && preg_match('/^01[3-9]\d{8}$/', $digits)) {
            return '+88'.$digits;
        }

        // Bangladesh without the plus: 8801XXXXXXXXX
        if (! $hasPlus && preg_match('/^8801[3-9]\d{8}$/', $digits)) {
            return '+'.$digits;
        }

        if ($hasPlus && strlen($digits) >= 8 && strlen($digits) <= 15) {
            return '+'.$digits;
        }

        return null;
    }

    public static function looksLikePhone(string $input): bool
    {
        return ! str_contains($input, '@') && preg_match('/^[\d\s\-\+\(\)]{8,}$/', trim($input)) === 1;
    }
}
