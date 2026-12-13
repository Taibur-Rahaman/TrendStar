<?php

namespace App\Domain\Subscriptions;

use App\Domain\SmartMatch\SmartMatchScorer;
use App\Models\CreatorProfile;
use App\Models\User;

/**
 * Sponsor Premium suggestion lists.
 *
 * Membership is the sponsor_premium plan. The sponsor's primary niche comes
 * from the subscription meta.niche (chosen at subscribe time), falling back
 * to the brand profile category.
 *
 * List rule (locked): Top creators (TrendScore >= config top_trend_score)
 * appear free; non-top creators appear only with an active Creator Boost;
 * neither-top-nor-paid does not appear. Badge is "Top" when top (even if
 * also paid), "Premium" when paid but not top. Within each group, boosted
 * creators are shown first (the Creator Boost perk), then by score.
 */
final class SponsorMatchService
{
    public function __construct(
        private readonly SmartMatchScorer $scorer = new SmartMatchScorer,
    ) {}

    /** @return array{primary: SponsorMatchSuggestion[], adjacent: SponsorMatchSuggestion[]} */
    public function suggestionsFor(User $sponsor): array
    {
        $groups = ['primary' => [], 'adjacent' => []];

        $subscription = $sponsor->subscriptions()
            ->where('plan', SubscriptionPlan::SponsorPremium)
            ->where('status', 'active')
            ->where('ends_at', '>', now())
            ->latest()
            ->first();

        if (! $subscription) {
            return $groups;
        }

        $primary = $subscription->meta['niche'] ?? $sponsor->brandProfile?->category;

        if (! is_string($primary) || $primary === '') {
            return $groups;
        }

        $adjacent = (array) config('trendstar.niche_map.'.$primary, []);
        $topScore = (int) config('trendstar.top_trend_score', 80);

        // Creator Boost perk "Shown first in new campaign matches" (WS-3
        // G6): boosted creators sort before unboosted ones within each
        // group, then by score. The paid flag is used for ordering only
        // and never reaches the suggestion DTO (see SponsorMatchSuggestion).
        $ranked = ['primary' => [], 'adjacent' => []];

        foreach (CreatorProfile::with('user')->get() as $creator) {
            $group = $this->groupFor($creator, $primary, $adjacent);

            if ($group === null) {
                continue;
            }

            $isTop = (int) $creator->trend_score >= $topScore;
            $isPaid = $creator->user?->hasActiveSubscription(SubscriptionPlan::CreatorBoost) ?? false;

            if (! $isTop && ! $isPaid) {
                continue;
            }

            $ranked[$group][] = [
                'paid' => $isPaid,
                'suggestion' => new SponsorMatchSuggestion(
                    creator: $creator,
                    badge: $isTop ? 'Top' : 'Premium',
                    group: $group,
                    score: $this->scorer->score($creator, $primary, $adjacent),
                ),
            ];
        }

        foreach ($ranked as $group => $entries) {
            usort($entries, fn (array $a, array $b) => ($b['paid'] <=> $a['paid'])
                ?: $b['suggestion']->score <=> $a['suggestion']->score
                ?: $a['suggestion']->creator->id <=> $b['suggestion']->creator->id);
            $groups[$group] = array_map(fn (array $entry) => $entry['suggestion'], $entries);
        }

        return $groups;
    }

    /** @param  string[]  $adjacent */
    private function groupFor(CreatorProfile $creator, string $primary, array $adjacent): ?string
    {
        if (SmartMatchScorer::matchesNiche($creator, $primary)) {
            return 'primary';
        }

        foreach ($adjacent as $niche) {
            if (SmartMatchScorer::matchesNiche($creator, $niche)) {
                return 'adjacent';
            }
        }

        return null;
    }
}
