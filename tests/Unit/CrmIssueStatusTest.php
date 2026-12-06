<?php

namespace Tests\Unit;

use App\Domain\Crm\CrmIssueStatus;
use PHPUnit\Framework\TestCase;

class CrmIssueStatusTest extends TestCase
{
    public function test_happy_path_lifecycle(): void
    {
        $this->assertTrue(CrmIssueStatus::canTransition('open', 'in_progress'));
        $this->assertTrue(CrmIssueStatus::canTransition('in_progress', 'waiting'));
        $this->assertTrue(CrmIssueStatus::canTransition('waiting', 'resolved'));
        $this->assertTrue(CrmIssueStatus::canTransition('resolved', 'closed'));
    }

    public function test_illegal_transitions_are_rejected(): void
    {
        $this->assertFalse(CrmIssueStatus::canTransition('open', 'resolved'));
        $this->assertFalse(CrmIssueStatus::canTransition('open', 'waiting'));
        $this->assertFalse(CrmIssueStatus::canTransition('waiting', 'open'));
        $this->assertFalse(CrmIssueStatus::canTransition('resolved', 'open'));
        $this->assertFalse(CrmIssueStatus::canTransition('bogus', 'open'));
        $this->assertFalse(CrmIssueStatus::canTransition('open', 'bogus'));
    }

    public function test_closed_is_terminal_but_resolved_can_reopen(): void
    {
        $this->assertTrue(CrmIssueStatus::isTerminal('closed'));
        $this->assertFalse(CrmIssueStatus::isTerminal('resolved'));
        $this->assertSame([], CrmIssueStatus::allowedFrom('closed'));
        $this->assertTrue(CrmIssueStatus::canTransition('resolved', 'in_progress'));
        $this->assertSame('In Progress', CrmIssueStatus::label('in_progress'));
    }
}
