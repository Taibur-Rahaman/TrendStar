<?php

namespace App\Domain\Social;

use App\Models\BrandProfile;
use App\Models\CreatorProfile;
use App\Models\Deal;
use App\Models\TrendScore;
use Illuminate\Support\Facades\Schema;

/**
 * TrendScore: how well a creator performs for one brand, 0-100.
 *
 * Components (weights are configurable starting values in
 * config/trendstar.php — NOT locked truth, owner/admin to tune):
 *   views per BDT 1 (40), on-time delivery rate (30),
 *   revision rate (20), pair history (10).
 * Followers are NOT an input. A clipping fake-view flag caps the
 * score. Under 3 completed deals the score is provisional.
 */
final class TrendScoreService
{
    /** @param array<string, int> $weights */
    public function __construct(
        private readonly array $weights = ['views_per_taka' => 40, 'on_time_rate' => 30, 'revision_rate' => 20, 'pair_history' => 10],
        private readonly int $viewsPerTakaBenchmark = 10,
        private readonly int $fakeViewScoreCap = 40,
        private readonly int $minimumDealsForPublicScore = 3,
    ) {}

    public static function fromConfig(): self
    {
        $cfg = config('trendstar.trend_score', []);

        return new self(
            weights: $cfg['weights'] ?? ['views_per_taka' => 40, 'on_time_rate' => 30, 'revision_rate' => 20, 'pair_history' => 10],
            viewsPerTakaBenchmark: (int) ($cfg['views_per_taka_benchmark'] ?? 10),
            fakeViewScoreCap: (int) ($cfg['fake_view_score_cap'] ?? 40),
            minimumDealsForPublicScore: (int) ($cfg['minimum_deals_for_public_score'] ?? 3),
        );
    }

    /**
     * @return array{score: int, components: array<string, float|null>, provisional: bool, deals_count: int}
     */
    public function compute(TrendScoreInput $input): array
    {
        $scores = [
            'views_per_taka' => $input->viewsPerTaka === null
                ? null
                : min(100.0, ($input->viewsPerTaka / $this->viewsPerTakaBenchmark) * 100),
            'on_time_rate' => $input->onTimeRate === null ? null : $input->onTimeRate * 100,
            'revision_rate' => $input->revisionRate === null ? null : (1 - $input->revisionRate) * 100,
            'pair_history' => $input->pairHistoryScore,
        ];

        $totalWeight = 0;
        $weighted = 0.0;
        foreach ($scores as $key => $score) {
            if ($score === null) {
                continue;
            }
            $totalWeight += $this->weights[$key] ?? 0;
            $weighted += $score * ($this->weights[$key] ?? 0);
        }

        $score = $totalWeight > 0 ? (int) round($weighted / $totalWeight) : 0;

        if ($input->fakeViewFlag) {
            $score = min($score, $this->fakeViewScoreCap);
        }

        return [
            'score' => max(0, min(100, $score)),
            'components' => $scores,
            'provisional' => $input->completedDeals < $this->minimumDealsForPublicScore,
            'deals_count' => $input->completedDeals,
        ];
    }

    /** Stored score for one pair, or null when the pair has no completed deals. */
    public function pairScore(int $brandUserId, int $creatorUserId): ?int
    {
        $input = $this->inputForPair($brandUserId, $creatorUserId);

        if ($input === null) {
            return null;
        }

        return $this->compute($input)['score'];
    }

    /** Recompute, store, and sync the denormalized creator profile score. */
    public function refreshForPair(int $brandUserId, int $creatorUserId): ?TrendScore
    {
        $input = $this->inputForPair($brandUserId, $creatorUserId);

        if ($input === null) {
            return null;
        }

        $result = $this->compute($input);

        // B-side readers key on profile ids (CreatorProfile::trendScores()),
        // so resolve them at write time from the user ids. A missing profile
        // (no profile yet for that user) stays NULL, as before — the columns
        // are nullable and the denormalized creator_profiles.trend_score
        // sync below still carries the score to the profile-keyed readers
        // (SmartMatchScorer, SponsorMatchService, CreatorLadder, CreatorGrid).
        $record = TrendScore::updateOrCreate(
            ['brand_user_id' => $brandUserId, 'creator_user_id' => $creatorUserId],
            [
                'score' => $result['score'],
                'components' => $result['components'],
                'deals_count' => $result['deals_count'],
                'provisional' => $result['provisional'],
                'creator_profile_id' => CreatorProfile::where('user_id', $creatorUserId)->value('id'),
                'brand_profile_id' => BrandProfile::where('user_id', $brandUserId)->value('id'),
                'calculated_at' => now(),
            ],
        );

        CreatorProfile::where('user_id', $creatorUserId)
            ->update(['trend_score' => $result['score']]);

        return $record;
    }

    /** Refresh every pair that has at least one completed deal. Returns pairs refreshed. */
    public function refreshAll(): int
    {
        $pairs = Deal::completed()
            ->select('brand_user_id', 'creator_user_id')
            ->distinct()
            ->get();

        $count = 0;
        foreach ($pairs as $pair) {
            if ($this->refreshForPair((int) $pair->brand_user_id, (int) $pair->creator_user_id) !== null) {
                $count++;
            }
        }

        return $count;
    }

    private function inputForPair(int $brandUserId, int $creatorUserId): ?TrendScoreInput
    {
        // Eager-load the campaign up front: strict mode forbids lazy-loading it later.
        $deals = Deal::completed()
            ->with('campaign')
            ->where('brand_user_id', $brandUserId)
            ->where('creator_user_id', $creatorUserId)
            ->get();

        if ($deals->isEmpty()) {
            return null;
        }

        $withDraft = $deals->filter(fn (Deal $d) => $d->draft_submitted_at !== null && $d->draft_review_due_at !== null);
        $onTimeRate = $withDraft->isEmpty()
            ? null
            : $withDraft->filter(fn (Deal $d) => $d->draft_submitted_at <= $d->draft_review_due_at)->count() / $withDraft->count();

        // Per-deal delivered views feed the views component only if a
        // delivered_views column exists (checked, never assumed).
        $viewsPerTaka = null;
        if (Schema::hasColumn('deals', 'delivered_views')) {
            $amountMinor = (int) $deals->sum('amount_minor');
            $views = (int) $deals->sum('delivered_views');
            if ($amountMinor > 0) {
                $viewsPerTaka = $views / ($amountMinor / 100);
            }
        }

        // Revision rate is excluded until a lane records revisions.
        // Fake-view flag defaults false until the clipping lane wires it.
        $previous = TrendScore::where('brand_user_id', $brandUserId)
            ->where('creator_user_id', $creatorUserId)
            ->first();

        return new TrendScoreInput(
            viewsPerTaka: $viewsPerTaka,
            onTimeRate: $onTimeRate,
            revisionRate: null,
            fakeViewFlag: false,
            pairHistoryScore: $previous !== null ? (float) $previous->score : null,
            completedDeals: $deals->count(),
        );
    }
}
