<?php

namespace Tests\Unit;

use App\Domain\Disputes\DisputeWindow;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class DisputeWindowTest extends TestCase
{
    public function test_hold_release_is_approved_plus_7_days(): void
    {
        $approved = CarbonImmutable::parse('2026-12-01 10:00:00');

        $this->assertSame('2026-12-08 10:00:00', DisputeWindow::holdReleaseAt($approved)->format('Y-m-d H:i:s'));
    }

    public function test_can_open_inside_the_hold(): void
    {
        $approved = CarbonImmutable::parse('2026-12-01 10:00:00');

        $this->assertTrue(DisputeWindow::canOpen($approved, CarbonImmutable::parse('2026-12-03 10:00:00')));
        $this->assertTrue(DisputeWindow::canOpen($approved, CarbonImmutable::parse('2026-12-08 10:00:00')));
    }

    public function test_cannot_open_before_approval(): void
    {
        $this->assertFalse(DisputeWindow::canOpen(null, CarbonImmutable::parse('2026-12-03 10:00:00')));
    }

    public function test_cannot_open_after_the_hold_ends(): void
    {
        $approved = CarbonImmutable::parse('2026-12-01 10:00:00');

        $this->assertFalse(DisputeWindow::canOpen($approved, CarbonImmutable::parse('2026-12-08 10:00:01')));
        $this->assertTrue(DisputeWindow::isAfterHold($approved, CarbonImmutable::parse('2026-12-09 10:00:00')));
    }
}
