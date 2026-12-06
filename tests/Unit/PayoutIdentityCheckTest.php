<?php

namespace Tests\Unit;

use App\Domain\Verification\PayoutIdentityCheck;
use App\Models\PayoutMethod;
use PHPUnit\Framework\TestCase;

class PayoutIdentityCheckTest extends TestCase
{
    public function test_same_phone_in_different_formats_blocks(): void
    {
        $this->assertTrue(PayoutIdentityCheck::blocked('01712-345678', '+8801712345678'));
        $this->assertSame(
            'The brand and the creator share the same phone number.',
            PayoutIdentityCheck::reason('01712345678', '8801712345678')
        );
    }

    public function test_same_payout_account_hash_blocks(): void
    {
        $hash = PayoutMethod::hashRef('01712345678');

        $this->assertTrue(PayoutIdentityCheck::blocked(null, null, $hash, $hash));
        $this->assertSame(
            'The brand and the creator share the same payout account.',
            PayoutIdentityCheck::reason(null, null, $hash, $hash)
        );
    }

    public function test_different_phone_and_payout_do_not_block(): void
    {
        $this->assertFalse(PayoutIdentityCheck::blocked(
            '01712345678',
            '01812345678',
            PayoutMethod::hashRef('01712345678'),
            PayoutMethod::hashRef('01812345678'),
        ));
        $this->assertNull(PayoutIdentityCheck::reason('01712345678', '01812345678'));
        $this->assertFalse(PayoutIdentityCheck::blocked(null, null));
    }
}
