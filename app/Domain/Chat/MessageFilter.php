<?php

namespace App\Domain\Chat;

/**
 * Chat filter. Blocks ONLY what can move a deal off-platform:
 * phone numbers (incl. bKash/Nagad numbers, which are phone numbers)
 * and external links. Price numbers are ALLOWED; internal
 * trendstar.com.bd links are ALLOWED.
 */
final class MessageFilter
{
    /** Bangladeshi mobile: 01[3-9] + 8 digits, with optional +, 880, spaces or dashes. */
    private const PHONE_PATTERN = '/(?:\+?880|0)?[\s\-]*1[3-9][\s\-]*\d[\s\-]?\d[\s\-]?\d[\s\-]?\d[\s\-]?\d[\s\-]?\d[\s\-]?\d[\s\-]?\d/u';

    public static function blockedReason(?string $body): ?string
    {
        $body = (string) $body;
        if (trim($body) === '') {
            return 'Message cannot be empty.';
        }
        if (preg_match(self::PHONE_PATTERN, $body)) {
            return 'Phone numbers are not allowed in chat. Use the in-platform chat only.';
        }
        if (preg_match('/\b\d[\d\s\-]{10,}\d\b/', $body)) {
            return 'Phone numbers are not allowed in chat. Use the in-platform chat only.';
        }
        if (preg_match('/\b(?:bkash|nagad|rocket|upay)\b/i', $body) && preg_match('/\d{6,}/', $body)) {
            return 'Payment account numbers are not allowed in chat.';
        }
        foreach (self::externalHosts($body) as $host) {
            $host = mb_strtolower($host);
            if ($host === 'trendstar.com.bd' || str_ends_with($host, '.trendstar.com.bd')) {
                continue;
            }

            return 'External links are not allowed in chat.';
        }

        return null;
    }

    public static function isBlocked(?string $body): bool
    {
        return self::blockedReason($body) !== null;
    }

    /** Hosts found in http(s):// or www. links in the text. */
    private static function externalHosts(string $body): array
    {
        preg_match_all('/(?:https?:\/\/|www\.)([^\s\/:?#]+)/i', $body, $m);

        return $m[1] ?? [];
    }
}
