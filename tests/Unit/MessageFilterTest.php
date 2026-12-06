<?php

namespace Tests\Unit;

use App\Domain\Chat\MessageFilter;
use PHPUnit\Framework\TestCase;

class MessageFilterTest extends TestCase
{
    public function test_plain_phone_number_is_blocked(): void
    {
        $this->assertTrue(MessageFilter::isBlocked('Call me on 01712345678'));
    }

    public function test_spaced_phone_number_is_blocked(): void
    {
        $this->assertTrue(MessageFilter::isBlocked('My bKash is +880 17-1234-5678'));
    }

    public function test_bkash_number_mention_is_blocked(): void
    {
        $this->assertTrue(MessageFilter::isBlocked('Send to my bKash 01987654321'));
    }

    public function test_external_link_is_blocked(): void
    {
        $this->assertTrue(MessageFilter::isBlocked('Watch https://example.com/video first'));
        $this->assertSame('External links are not allowed in chat.', MessageFilter::blockedReason('Watch https://example.com/video first'));
    }

    public function test_price_numbers_are_allowed(): void
    {
        $this->assertFalse(MessageFilter::isBlocked('My rate is BDT 5,000 for the reel.'));
        $this->assertFalse(MessageFilter::isBlocked('Can we do 10000 for two reels?'));
    }

    public function test_internal_trendstar_link_is_allowed(): void
    {
        $this->assertFalse(MessageFilter::isBlocked('See https://trendstar.com.bd/campaigns for details'));
        $this->assertFalse(MessageFilter::isBlocked('Check www.trendstar.com.bd/help'));
    }
}
