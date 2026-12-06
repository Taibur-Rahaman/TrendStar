<?php

namespace App\Domain\Clipping;

use App\Models\ClippingRateFloor;

/**
 * Minimum rate per 1,000 views for a category (minor units).
 * The Admin-set floor in `clipping_rate_floors` wins; otherwise the
 * config defaults in trendstar.php apply. Floor values are placeholders
 * pending Admin-set values (plan open question Q13).
 */
final class RateFloorResolver
{
    public static function floorFor(string $category): int
    {
        $row = ClippingRateFloor::query()->where('category', $category)->first();

        if ($row !== null) {
            return (int) $row->rate_per_1000_minor;
        }

        $defaults = config('trendstar.clipping.rate_floors_minor', []);

        return (int) ($defaults[$category] ?? $defaults['default'] ?? 0);
    }

    public static function meetsFloor(string $category, int $ratePer1000Minor): bool
    {
        return $ratePer1000Minor >= self::floorFor($category);
    }
}
