<?php

namespace App\Domain\LaneI;

use App\Domain\Deals\DealTimeline;
use App\Domain\Referral\ReferralLedgerService;
use App\Models\ChallengeEntry;
use App\Models\ChallengePool;
use App\Models\ChallengePrize;
use App\Models\Deal;
use App\Models\User;
use App\Support\DeadlockRetry;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Challenge Campaign.
 *
 * createPool() escrows the whole pool upfront. submitEntry() takes one
 * video per creator; views count only inside the 30-day window from
 * submission. judge() ranks by counted views (ties: earliest submission),
 * pays the top 3 from the prize split and every participant from the
 * remainder, capped at the pool — and every payout becomes a
 * `challenge_prize` Deal with the 30% cut, the cashback rule and a 7-day
 * hold. There is no admin rank override: the ranking is the views.
 *
 * No live view-count API exists — views arrive as reports via recordViews().
 */
final class ChallengeService
{
    /**
     * @param  array{hashtag: string, theme: string, participant_limit: int, pool_amount_minor: int, participation_pay_minor: int, entry_deadline: CarbonInterface|string, prize_split?: array<int, int>}  $data
     */
    public function createPool(User $brand, array $data): ChallengePool
    {
        $min = (int) config('live_challenge_gifting.challenge_min_participants', 10);
        $max = (int) config('live_challenge_gifting.challenge_max_participants', 20);
        $limit = (int) $data['participant_limit'];

        if ($limit < $min || $limit > $max) {
            throw new InvalidArgumentException("A challenge pool needs {$min}–{$max} participants.");
        }
        if ((int) $data['pool_amount_minor'] <= 0) {
            throw new InvalidArgumentException('Pool amount must be positive.');
        }
        if ((int) $data['participation_pay_minor'] < 0) {
            throw new InvalidArgumentException('Participation pay cannot be negative.');
        }

        $split = $data['prize_split'] ?? config('live_challenge_gifting.challenge_default_prize_split', [50, 30, 20]);
        if (array_sum($split) > 100) {
            throw new InvalidArgumentException('Prize split cannot exceed 100% of the pool.');
        }

        $pool = new ChallengePool;
        $pool->forceFill([
            'brand_user_id' => $brand->id,
            'hashtag' => $data['hashtag'],
            'theme' => $data['theme'],
            'participant_limit' => $limit,
            'pool_amount_minor' => (int) $data['pool_amount_minor'],
            'participation_pay_minor' => (int) $data['participation_pay_minor'],
            'prize_split' => array_values($split),
            'entry_deadline' => $data['entry_deadline'],
            'currency' => config('trendstar.default_currency', 'BDT'),
            'status' => 'escrowed',
            'escrowed_at' => now(),
        ])->save();

        return $pool->fresh();
    }

    /** One video per creator per pool; entries close at the deadline. */
    public function submitEntry(ChallengePool $pool, User $creator, string $videoUrl, ?CarbonInterface $submittedAt = null): ChallengeEntry
    {
        return DeadlockRetry::transaction(fn () => $this->submitEntryLocked($pool, $creator, $videoUrl, $submittedAt));
    }

    private function submitEntryLocked(ChallengePool $pool, User $creator, string $videoUrl, ?CarbonInterface $submittedAt): ChallengeEntry
    {
        // Lock the pool so the one-entry and participant-limit checks
        // serialise (the DB unique backs one-entry, but not the limit).
        ChallengePool::query()->whereKey($pool->id)->lockForUpdate()->firstOrFail();
        $pool->refresh();

        $submittedAt ??= now();

        // Self-dealing guard (same rule as CampaignPolicy::apply — nobody
        // enters their own campaign): the pool's brand must not enter its
        // own challenge, report its own views and win its own prize pool
        // and participation pay back.
        if ((int) $pool->brand_user_id === (int) $creator->id) {
            throw new InvalidArgumentException('You cannot enter your own challenge.');
        }
        if ($pool->status !== 'escrowed') {
            throw new InvalidArgumentException('This challenge is no longer taking entries.');
        }
        if ($submittedAt->greaterThan($pool->entry_deadline)) {
            throw new InvalidArgumentException('The entry deadline has passed.');
        }
        if ($pool->entries()->where('creator_user_id', $creator->id)->exists()) {
            throw new InvalidArgumentException('A creator can submit only one video per challenge.');
        }
        if ($pool->entries()->count() >= $pool->participant_limit) {
            throw new InvalidArgumentException('This challenge is full.');
        }

        $entry = new ChallengeEntry;
        $entry->forceFill([
            'challenge_pool_id' => $pool->id,
            'creator_user_id' => $creator->id,
            'video_url' => $videoUrl,
            'submitted_at' => $submittedAt,
            'counted_views' => 0,
            'status' => 'submitted',
        ])->save();

        return $entry->fresh();
    }

    /**
     * Record a view report for an entry. Views reported outside the 30-day
     * window from submission are ignored — never counted — but the report
     * is still kept as an audit row with counted_views 0.
     */
    public function recordViews(ChallengeEntry $entry, int $views, ?CarbonInterface $reportedAt = null): ChallengeEntry
    {
        $reportedAt ??= now();

        if ($views < 0) {
            throw new InvalidArgumentException('Views cannot be negative.');
        }

        DeadlockRetry::transaction(function () use ($entry, $views, $reportedAt) {
            // Lock pool -> entry (judge() locks the pool first too) and
            // re-read both: a view report racing judging, or two reports
            // racing each other, cannot move counted views after prizes
            // are fixed or lose an increment.
            $pool = ChallengePool::query()->whereKey($entry->challenge_pool_id)->lockForUpdate()->firstOrFail();
            ChallengeEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $entry->refresh();

            if ($entry->status === 'paid' || $pool->status === 'judged') {
                throw new InvalidArgumentException('This challenge has already been judged.');
            }

            $counted = $entry->viewWindowOpenAt($reportedAt) ? $views : 0;

            $entry->viewReports()->create([
                'reported_views' => $views,
                'counted_views' => $counted,
                'reported_at' => $reportedAt,
            ]);

            if ($counted > 0) {
                $entry->forceFill(['counted_views' => $entry->counted_views + $counted])->save();
            }
        });

        return $entry->fresh();
    }

    /**
     * Rank by counted views, ties by earliest submission. Top 3 take the
     * prize split of the pool; every participant is paid from the remainder,
     * capped so prizes + participation never exceed the pool. Each payout
     * becomes a `challenge_prize` Deal (30% cut + cashback rule, 7-day hold).
     */
    public function judge(ChallengePool $pool): ChallengePool
    {
        return DeadlockRetry::transaction(fn () => $this->judgeLocked($pool));
    }

    private function judgeLocked(ChallengePool $pool): ChallengePool
    {
        ChallengePool::query()->whereKey($pool->id)->lockForUpdate()->firstOrFail();
        $pool->refresh();

        if ($pool->status === 'judged') {
            throw new InvalidArgumentException('This challenge has already been judged.');
        }

        $entries = $pool->entries()
            ->orderByDesc('counted_views')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get();

        $split = $pool->prizeSplit();
        $prizes = [];
        $prizeTotal = 0;
        foreach ($entries->take(3) as $i => $entry) {
            $gross = intdiv($pool->pool_amount_minor * ($split[$i] ?? 0) + 50, 100);
            $prizes[$entry->id] = ['entry' => $entry, 'rank' => $i + 1, 'gross' => $gross];
            $prizeTotal += $gross;
        }

        // Participation comes from what is left, capped by the pool.
        $remainder = max(0, $pool->pool_amount_minor - $prizeTotal);
        $participantCount = $entries->count();
        $participationEach = $participantCount > 0
            ? min($pool->participation_pay_minor, intdiv($remainder, $participantCount))
            : 0;

        $now = now();

        DeadlockRetry::transaction(function () use ($pool, $entries, $prizes, $participationEach, $now) {
            foreach ($entries as $i => $entry) {
                $entry->forceFill(['rank' => $i + 1, 'status' => 'ranked'])->save();

                if (isset($prizes[$entry->id])) {
                    $this->payOut($pool, $entry, 'prize', $prizes[$entry->id]['rank'], $prizes[$entry->id]['gross'], $now);
                }
            }

            foreach ($entries as $entry) {
                if ($participationEach > 0) {
                    $this->payOut($pool, $entry, 'participation', null, $participationEach, $now);
                }
                $entry->forceFill(['status' => 'paid'])->save();
            }

            $pool->forceFill(['status' => 'judged', 'judged_at' => $now])->save();
        });

        return $pool->fresh();
    }

    private function payOut(ChallengePool $pool, ChallengeEntry $entry, string $kind, ?int $rank, int $gross, CarbonInterface $now): ChallengePrize
    {
        // Serialise the monthly deal-number count per creator.
        User::query()->whereKey($entry->creator_user_id)->lockForUpdate()->firstOrFail();

        $split = LaneIPayoutSplit::split($gross, $entry->creator_user_id, $now);

        $deal = new Deal;
        $deal->forceFill([
            'reference' => self::nextReference(),
            'brand_user_id' => $pool->brand_user_id,
            'creator_user_id' => $entry->creator_user_id,
            'title' => "Challenge {$pool->hashtag} — {$kind}".($rank ? " (rank {$rank})" : ''),
            'amount_minor' => $gross,
            'currency' => $pool->currency,
            'commission_minor' => $split->commissionMinor,
            'platform_cut_minor' => $split->commissionMinor, // standard name; commission_minor kept alongside
            'cashback_minor' => $split->cashbackMinor,
            'creator_net_minor' => $split->creatorNetMinor,
            'source' => 'challenge_prize',
            'status' => 'in_hold',
            'approved_at' => $now,
            'payout_release_at' => DealTimeline::payoutReleaseAt($now),
        ])->save();

        // MERGE (Lane G INTEGRATION §7): freeze the brand's current referral
        // partners onto the deal.
        app(ReferralLedgerService::class)->snapshotPartners($deal);

        $prize = new ChallengePrize;
        $prize->forceFill([
            'challenge_pool_id' => $pool->id,
            'challenge_entry_id' => $entry->id,
            'creator_user_id' => $entry->creator_user_id,
            'deal_id' => $deal->id,
            'kind' => $kind,
            'rank' => $rank,
            'gross_minor' => $gross,
            'currency' => $pool->currency,
        ])->save();

        return $prize->fresh();
    }

    /** Unique deal reference, e.g. TS-20418. Brief 1 has no generator; retry on collision. */
    private static function nextReference(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $reference = 'TS-'.random_int(10000, 99999);
            if (! Deal::where('reference', $reference)->exists()) {
                return $reference;
            }
        }

        return 'TS-'.Str::upper(Str::random(8));
    }
}
