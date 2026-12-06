<?php

namespace App\Domain\Subscriptions;

use App\Models\CreatorProfile;

/**
 * One creator suggestion for a sponsor. Carries NO paid flag: who paid is
 * never disclosed beyond the badge ("Top" or "Premium").
 */
final class SponsorMatchSuggestion
{
    public function __construct(
        public readonly CreatorProfile $creator,
        public readonly string $badge, // Top | Premium
        public readonly string $group, // primary | adjacent
        public readonly int $score, // 0–100 Smart Match score
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'creator_profile_id' => $this->creator->id,
            'display_name' => $this->creator->display_name,
            'category' => $this->creator->category,
            'niche_label' => $this->creator->niche_label,
            'badge' => $this->badge,
            'group' => $this->group,
            'score' => $this->score,
        ];
    }
}
