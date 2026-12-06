<?php

namespace App\Enums;

/** One account, two roles. Admin is not a mode: admins use a separate guard and table. */
enum Mode: string
{
    case Creator = 'creator';
    case Brand = 'brand';

    public function label(): string
    {
        return match ($this) {
            self::Creator => 'Creator',
            self::Brand => 'Brand',
        };
    }
}
