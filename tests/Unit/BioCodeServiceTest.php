<?php

namespace Tests\Unit;

use App\Domain\BioCode\BioCodeService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class BioCodeServiceTest extends TestCase
{
    private BioCodeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new BioCodeService;
    }

    public function test_generates_code_in_ts_xxxxx_format(): void
    {
        $code = $this->service->generateCode();

        $this->assertMatchesRegularExpression('/^TS-[A-Z2-9]{5}$/', $code);
        $this->assertTrue($this->service->isValidFormat($code));
    }

    public function test_hash_never_stores_plaintext_but_verifies(): void
    {
        $code = $this->service->generateCode();
        $hash = $this->service->hashCode($code);

        $this->assertNotSame($code, $hash);
        $this->assertSame(64, strlen($hash));
        $this->assertTrue($this->service->matches($code, $hash));
        $this->assertFalse($this->service->matches('TS-AAAAA', $hash));
    }

    public function test_invalid_formats_are_rejected(): void
    {
        $this->assertFalse($this->service->isValidFormat('TS-123'));
        $this->assertFalse($this->service->isValidFormat('TS-ABCDE1'));
        $this->assertFalse($this->service->isValidFormat('XX-ABCDE'));
        $this->assertFalse($this->service->isValidFormat('TS-00000'));
    }

    public function test_code_expires_after_15_minutes(): void
    {
        $issued = new DateTimeImmutable('2026-12-06 10:00:00');
        $expires = $this->service->expiresAt($issued);

        $this->assertSame('2026-12-06 10:15:00', $expires->format('Y-m-d H:i:s'));
        $this->assertFalse($this->service->isExpired($expires, new DateTimeImmutable('2026-12-06 10:14:59')));
        $this->assertTrue($this->service->isExpired($expires, new DateTimeImmutable('2026-12-06 10:15:01')));
    }

    public function test_check_limit_is_10_and_blocks_after_expiry(): void
    {
        $expires = new DateTimeImmutable('2026-12-06 10:15:00');

        $this->assertSame(10, $this->service->checksRemaining(0));
        $this->assertSame(0, $this->service->checksRemaining(10));
        $this->assertTrue($this->service->canCheck(9, $expires, new DateTimeImmutable('2026-12-06 10:00:00')));
        $this->assertFalse($this->service->canCheck(10, $expires, new DateTimeImmutable('2026-12-06 10:00:00')));
        $this->assertFalse($this->service->canCheck(0, $expires, new DateTimeImmutable('2026-12-06 10:16:00')));
    }

    public function test_recheck_is_due_90_days_after_verification(): void
    {
        $verified = new DateTimeImmutable('2026-12-06 10:00:00');
        $due = $this->service->recheckDueAt($verified);

        $this->assertSame('2027-03-06 10:00:00', $due->format('Y-m-d H:i:s'));
        $this->assertFalse($this->service->isRecheckDue($due, new DateTimeImmutable('2027-03-05 10:00:00')));
        $this->assertTrue($this->service->isRecheckDue($due, new DateTimeImmutable('2027-03-06 10:00:00')));
        $this->assertFalse($this->service->isRecheckDue(null));
    }
}
