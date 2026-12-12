<?php

namespace Tests;

use App\Domain\Referral\SourceAttributionService;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Record one stored "Where did you hear?" answer for a user, so a
     * test can reach the step behind a referral-source gate. For the
     * first-chat gate pass the other party (and the deal, for the
     * per-pair-per-deal key).
     */
    protected function answerSource(User $user, string $context, ?User $other = null, ?Deal $deal = null, string $source = 'google'): void
    {
        $pairKey = $other !== null
            ? SourceAttributionService::pairKey($user, $other, $deal)
            : null;

        app(SourceAttributionService::class)->record($user, $context, ['source' => $source], $pairKey);
    }
}
