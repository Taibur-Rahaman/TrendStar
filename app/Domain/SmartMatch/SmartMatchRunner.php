<?php

namespace App\Domain\SmartMatch;

use App\Domain\Subscriptions\SponsorMatchService;
use App\Domain\Subscriptions\SubscriptionPlan;
use App\Domain\Subscriptions\SubscriptionService;
use App\Models\SmartMatchScore;
use App\Models\User;

/**
 * Nightly Smart Match run: expires ended subscriptions first, then upserts
 * smart_match_scores for every active Sponsor Premium member. Idempotent —
 * rerunning stores the same rows.
 */
final class SmartMatchRunner
{
    public function __construct(
        private readonly SponsorMatchService $matches,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /** Returns how many scores were stored (inserted or updated). */
    public function run(?User $sponsor = null): int
    {
        $this->subscriptions->expireEnded();

        $sponsors = $sponsor !== null
            ? collect([$sponsor])
            : User::whereHas('subscriptions', fn ($q) => $q
                ->where('plan', SubscriptionPlan::SponsorPremium)
                ->where('status', 'active')
                ->where('ends_at', '>', now())
            )->get();

        $stored = 0;

        foreach ($sponsors as $member) {
            foreach ($this->matches->suggestionsFor($member) as $group => $suggestions) {
                foreach ($suggestions as $suggestion) {
                    SmartMatchScore::updateOrCreate(
                        [
                            'sponsor_user_id' => $member->id,
                            'creator_profile_id' => $suggestion->creator->id,
                        ],
                        [
                            'score' => $suggestion->score,
                            'group' => $group,
                            'badge' => $suggestion->badge,
                        ],
                    );
                    $stored++;
                }
            }
        }

        return $stored;
    }
}
