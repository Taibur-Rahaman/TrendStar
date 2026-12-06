<?php

namespace App\Domain\Deals;

use InvalidArgumentException;

/**
 * Add-on pricing. Percentage add-ons are priced off the deal base rate;
 * flat add-ons are fixed minor-unit amounts. The 30% commission applies
 * to base + add-ons together (see CommissionCalculator).
 */
final class AddonCatalog
{
    /** Percentage add-ons: code => percent. */
    private const PERCENT = [
        'usage_1_month' => 25,
        'usage_perpetual' => 50,
    ];

    /** Flat add-ons: code => amount in minor units (BDT). */
    private const FLAT = [
        'rush' => 50000,          // BDT 500
        'exclusivity' => 100000,  // BDT 1,000
        'raw_footage' => 30000,   // BDT 300
        'cross_post' => 20000,    // BDT 200
        'extra_revision' => 10000, // BDT 100 minimum
        'pinned_comment' => 15000, // BDT 150
        'bio_link_24h' => 10000,  // BDT 100
    ];

    public const WHITELISTING_RATES = [30, 40, 50];

    public const DEFAULT_WHITELISTING_RATE = 40;

    public static function codes(): array
    {
        return array_merge(array_keys(self::PERCENT), ['whitelisting'], array_keys(self::FLAT));
    }

    public static function isKnown(string $code): bool
    {
        return in_array($code, self::codes(), true);
    }

    /**
     * Price of one add-on in minor units.
     * $meta may carry ['rate' => 30|40|50] for whitelisting (default 40)
     * or ['amount_minor' => int] for extra_revision (min BDT 100).
     */
    public static function priceFor(string $code, int $baseMinor, array $meta = []): int
    {
        if (isset(self::PERCENT[$code])) {
            return intdiv($baseMinor * self::PERCENT[$code], 100);
        }

        if ($code === 'whitelisting') {
            $rate = (int) ($meta['rate'] ?? self::DEFAULT_WHITELISTING_RATE);
            if (! in_array($rate, self::WHITELISTING_RATES, true)) {
                throw new InvalidArgumentException('Whitelisting rate must be 30, 40 or 50.');
            }

            return intdiv($baseMinor * $rate, 100);
        }

        if (isset(self::FLAT[$code])) {
            if ($code === 'extra_revision' && isset($meta['amount_minor'])) {
                return max((int) $meta['amount_minor'], self::FLAT['extra_revision']);
            }

            return self::FLAT[$code];
        }

        throw new InvalidArgumentException("Unknown add-on code: {$code}");
    }

    /** Total add-on amount for a list of ['code' => ..., 'meta' => [...]] entries. */
    public static function totalFor(array $addons, int $baseMinor): int
    {
        $total = 0;
        foreach ($addons as $addon) {
            $total += self::priceFor($addon['code'], $baseMinor, $addon['meta'] ?? []);
        }

        return $total;
    }

    public static function labelFor(string $code): string
    {
        return match ($code) {
            'usage_1_month' => 'Usage rights — 1 month (+25%)',
            'usage_perpetual' => 'Usage rights — perpetual (+50%)',
            'whitelisting' => 'Whitelisting — per 30 days',
            'rush' => 'Rush delivery',
            'exclusivity' => 'Exclusivity',
            'raw_footage' => 'Raw footage',
            'cross_post' => 'Cross-post',
            'extra_revision' => 'Extra revision round',
            'pinned_comment' => 'Pinned comment',
            'bio_link_24h' => 'Bio link — 24h',
            default => $code,
        };
    }
}
