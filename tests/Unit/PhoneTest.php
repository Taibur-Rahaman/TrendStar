<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_bangladesh_formats_normalize_to_e164(): void
    {
        foreach (['01712345678', '01712-345678', '8801712345678', '+880 1712 345678'] as $input) {
            $this->assertSame('+8801712345678', Phone::normalize($input), $input);
        }
    }

    public function test_international_numbers_need_a_plus(): void
    {
        $this->assertSame('+447700900123', Phone::normalize('+44 7700 900123'));
        $this->assertNull(Phone::normalize('12345'));
        $this->assertNull(Phone::normalize('abc'));
    }
}
