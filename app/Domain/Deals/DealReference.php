<?php

namespace App\Domain\Deals;

use App\Models\Deal;

/** Unique deal references, e.g. TS-20418. */
final class DealReference
{
    public static function generate(): string
    {
        do {
            $reference = 'TS-'.random_int(10000, 99999);
        } while (Deal::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
