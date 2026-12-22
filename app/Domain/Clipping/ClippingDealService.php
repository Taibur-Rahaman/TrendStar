<?php

namespace App\Domain\Clipping;

use App\Domain\Deals\DealTimeline;
use App\Domain\Deals\MonthlyDealCounter;
use App\Domain\Money\CommissionCalculator;
use App\Domain\Payments\GatewayStub;
use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Social\SocialApiClientResolver;
use App\Domain\Verification\PayoutIdentityCheck;
use App\Models\Campaign;
use App\Models\CampaignApplication;
use App\Models\ClippingDeal;
use App\Models\ClippingViewSnapshot;
use App\Models\Deal;
use App\Models\EscrowHold;
use App\Models\Payout;
use App\Models\User;
use App\Models\WalletLedgerEntry;
use App\Support\DeadlockRetry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Clipping deal flow (Brief 1 base, no gateway calls):
 *  brand posts campaign (rate >= floor) -> bio-verified creator applies ->
 *  brand hires (Deal source=clipping + ClippingDeal) -> brand funds escrow ->
 *  creator posts + submits post link (30-day window starts) -> snapshots ->
 *  finalize at window end (Deal -> in_hold, payout +7d) -> release.
 */
final class ClippingDealService
{
    public function createCampaign(User $brand, array $data): Campaign
    {
        $rateMinor = (int) $data['rate_per_1000_minor'];
        $category = (string) $data['category'];

        if (! RateFloorResolver::meetsFloor($category, $rateMinor)) {
            throw new InvalidArgumentException(
                'Rate is below the minimum rate for '.$category.' ('.RateFloorResolver::floorFor($category).' minor per 1,000 views).'
            );
        }

        $budgetMinor = (int) $data['budget_minor'];

        return $brand->campaigns()->create([
            'title' => $data['title'],
            'brief' => $data['brief'] ?? null,
            'category' => $category,
            'budget_min_minor' => $budgetMinor,
            'budget_max_minor' => $budgetMinor,
            'currency' => $data['currency'] ?? config('trendstar.default_currency'),
            'deadline' => $data['deadline'] ?? null,
            'status' => 'open',
            'is_clipping' => true,
            'clipping_rate_per_1000_minor' => $rateMinor,
            'clipping_video_url' => $data['video_url'] ?? null,
            'clipping_video_path' => $data['video_path'] ?? null,
        ]);
    }

    /** Only bio-verified creators (verification = bio_code / connected) may apply. */
    public function apply(Campaign $campaign, User $creator, ?string $message = null): CampaignApplication
    {
        if (! $campaign->is_clipping) {
            throw new InvalidArgumentException('This campaign is not a clipping campaign.');
        }

        $profile = $creator->creatorProfile;

        if ($profile === null || ! $profile->isVerified()) {
            throw new InvalidArgumentException('Only creators with a verified handle can apply to clipping campaigns.');
        }

        $application = $campaign->applications()->make([
            'quoted_rate_minor' => (int) $campaign->clipping_rate_per_1000_minor,
            'message' => $message,
        ]);
        // user_id is not fillable on CampaignApplication; set it directly.
        $application->user_id = $creator->id;
        $application->save();

        return $application;
    }

    public function hire(Campaign $campaign, CampaignApplication $application): Deal
    {
        return DeadlockRetry::transaction(function () use ($campaign, $application) {
            // Lock application -> campaign (same order as HireService)
            // and re-read both before the hired check.
            CampaignApplication::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            $application->refresh();
            Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            $campaign->refresh();

            if (! $campaign->is_clipping) {
                throw new InvalidArgumentException('This campaign is not a clipping campaign.');
            }
            if ((int) $application->campaign_id !== (int) $campaign->id) {
                throw new InvalidArgumentException('Application does not belong to this campaign.');
            }
            if ($application->status === 'hired') {
                throw new InvalidArgumentException('This application was already hired.');
            }

            $budgetMinor = (int) $campaign->budget_max_minor;

            $deal = Deal::create([
                'reference' => 'TS-'.Str::upper(Str::random(10)),
                'campaign_id' => $campaign->id,
                'brand_user_id' => $campaign->user_id,
                'creator_user_id' => $application->user_id,
                'title' => $campaign->title,
                'source' => 'clipping',
                'amount_minor' => $budgetMinor,
                'currency' => $campaign->currency,
                'status' => 'awaiting_escrow',
            ]);

            // MERGE (Lane G INTEGRATION §7): freeze the brand's current referral
            // partners onto the deal.
            app(ReferralLedgerService::class)->snapshotPartners($deal);

            ClippingDeal::create([
                'deal_id' => $deal->id,
                'campaign_id' => $campaign->id,
                'video_url' => $campaign->clipping_video_url,
                'video_path' => $campaign->clipping_video_path,
                'rate_per_1000_minor' => (int) $campaign->clipping_rate_per_1000_minor,
                'category' => $campaign->category,
                'budget_minor' => $budgetMinor,
                'currency' => $campaign->currency,
            ]);

            $application->forceFill(['status' => 'hired'])->save();

            return $deal;
        });
    }

    /**
     * Escrow funding. M3: funding must actually move money — charge the
     * gateway stub, hold the budget in escrow, and write the ledger entry,
     * exactly like EscrowService::fund(). Previously this only flipped
     * the status, so finalize() promised payouts with no deposited money
     * behind them (any payout would have come out of the platform's pocket).
     */
    public function fund(Deal $deal): Deal
    {
        // Single-attempt on purpose: the gateway charge runs inside
        // this transaction, so a deadlock retry could charge twice
        // once a live gateway replaces the stub (see DeadlockRetry).
        return DB::transaction(fn () => $this->fundLocked($deal));
    }

    private function fundLocked(Deal $deal): Deal
    {
        Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
        $deal->refresh();

        if ($deal->status !== 'awaiting_escrow') {
            throw new InvalidArgumentException('Only a deal awaiting escrow can be funded.');
        }

        // Self-deal block (Batch 2, admin QA #48): same as EscrowService.
        if (PayoutIdentityCheck::blockedForDeal($deal)) {
            throw new InvalidArgumentException(
                'This deal cannot be funded: '.(PayoutIdentityCheck::reasonForDeal($deal) ?? 'the brand and the creator share the same identity.')
            );
        }

        $payment = GatewayStub::charge($deal, 'sslcommerz');
        $deal->forceFill(['gateway_fee_minor' => $payment->fee_minor, 'status' => 'funded', 'funded_at' => now()])->save();

        EscrowHold::create(['deal_id' => $deal->id, 'amount_minor' => (int) $deal->amount_minor, 'status' => 'held']);

        WalletLedgerEntry::record($deal->brand, 'escrow_funded', -((int) $deal->amount_minor + $payment->fee_minor), $deal, $payment->reference);

        return $deal->fresh();
    }

    /** Creator posts on their own page and submits the link: the 30-day window starts. */
    public function submitPostLink(Deal $deal, string $postUrl, ?CarbonInterface $now = null): ClippingDeal
    {
        // Fast-path refusal from fresh state, before any resolution
        // work. The authoritative check repeats under the lock below.
        $deal->refresh();
        $clipping = ClippingDeal::query()->where('deal_id', $deal->id)->first()
            ?? throw new InvalidArgumentException('This deal is not a clipping deal.');

        if ($deal->status !== 'funded') {
            throw new InvalidArgumentException('The post link can only be submitted after the brand funds escrow.');
        }
        if ($clipping->isPosted()) {
            throw new InvalidArgumentException('The post link was already submitted.');
        }

        // Facebook view fetch (DESIGN.md §8.6, G6): resolve the pasted
        // link into platform + video ID so the nightly refresh can
        // fetch that video's views. Canonical links resolve offline;
        // fb.watch / share short links are followed server-side
        // (SSRF-hardened allowlist inside FacebookShortLinkResolver —
        // no other host is ever fetched, so https://example.com/post/1
        // still just stores opaque); a numeric-page /posts/<id> link
        // resolves via its Graph video attachment when the Meta client
        // + a connected creator account exist. Anything unresolvable
        // leaves both columns NULL and stores the opaque post_url
        // exactly as before; the nightly refresh / hold-check retry
        // resolution for short/post links that failed here.
        //
        // Resolution may fetch over HTTP, so it happens here, BEFORE
        // any row lock is taken — never hold the deal/clipping locks
        // across a network call. A concurrent submit that wins the
        // lock first makes this one refuse below and discard its
        // resolved result.
        $resolved = (new ClippingPostLinkResolver(new SocialApiClientResolver))
            ->resolve($postUrl, (int) $deal->creator_user_id);

        $now = $now ?? now();
        $windowEnd = CarbonImmutable::instance($now)->addDays(ClippingEarnings::windowDays());

        return DeadlockRetry::transaction(function () use ($deal, $clipping, $postUrl, $resolved, $now, $windowEnd) {
            // Lock deal -> clipping deal (same order as finalize) and
            // re-read both: a simultaneous double-submit serialises,
            // and the loser refuses instead of overwriting the
            // winner's post link and restarting the 30-day window.
            Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
            $deal->refresh();
            ClippingDeal::query()->whereKey($clipping->id)->lockForUpdate()->firstOrFail();
            $clipping->refresh();

            if ($deal->status !== 'funded') {
                throw new InvalidArgumentException('The post link can only be submitted after the brand funds escrow.');
            }
            if ($clipping->isPosted()) {
                throw new InvalidArgumentException('The post link was already submitted.');
            }

            $clipping->forceFill([
                'post_url' => $postUrl,
                'posted_at' => $now,
                'view_window_start' => $now,
                'view_window_end' => $windowEnd,
                'post_platform' => $resolved['platform'] ?? null,
                'external_video_id' => $resolved['video_id'] ?? null,
            ])->save();

            $deal->forceFill(['status' => 'posted'])->save();

            return $clipping->fresh();
        });
    }

    /**
     * Record a view snapshot. $totalVideoViews is the optional second
     * figure (WS-1, plan §5.2): Meta's total_video_views (≥3s plays).
     * Null when the platform provides only one figure (YouTube/TikTok)
     * or insights were unavailable. Payout math reads views_total
     * only — this column is audit data until the payout-basis admin
     * setting wires up (WS-5/WS-6).
     */
    public function recordSnapshot(ClippingDeal $clipping, int $viewsTotal, string $source = 'api', ?CarbonInterface $readAt = null, ?int $totalVideoViews = null): ClippingViewSnapshot
    {
        return $clipping->snapshots()->create([
            'views_total' => $viewsTotal,
            'total_video_views' => $totalVideoViews,
            'source' => $source,
            'read_at' => $readAt ?? now(),
        ]);
    }

    /**
     * Finalize a posted deal whose 30-day window has ended.
     * Earnings are capped at budget; 30% commission, 10% cashback from the
     * creator's 2nd deal of the month (clipping counts toward the monthly
     * count). Deal -> in_hold, payout release = +7 days.
     *
     * M3-completion (WS-5A): fund() already charged the gateway, created
     * the EscrowHold and wrote the ledger entry — finalize() must finish
     * the money side the same way EscrowService::finaliseApproval() does:
     * stamp release_at = payout_release_at on the deal's escrow holds (so
     * EscrowService::releaseDue() can release them), queue a Payout for
     * the creator's net, and refund the unspent budget (budget - earnings)
     * to the brand's ledger. The gateway fee charged at funding is NOT
     * refunded, same as EscrowService::refundDeal — the ledger credit is
     * the book-of-record refund; any gateway/bank reversal is an ops
     * follow-up outside code. No payout row is created when the creator
     * net is 0, and no refund is recorded when earnings == budget.
     */
    public function finalize(ClippingDeal $clipping, ?CarbonInterface $now = null): ?Deal
    {
        $now = $now ?? now();
        $deal = $clipping->deal;

        return DeadlockRetry::transaction(function () use ($clipping, $deal, $now) {
            // Lock deal -> clipping deal and re-read state, so a
            // concurrent finalize cannot queue a second payout/refund.
            Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
            $deal->refresh();
            ClippingDeal::query()->whereKey($clipping->id)->lockForUpdate()->firstOrFail();
            $clipping->refresh();

            if (! $clipping->isPosted() || $deal->status !== 'posted') {
                return null;
            }
            if (! $clipping->windowHasEnded($now)) {
                return null;
            }
            if ($clipping->fake_view_flagged) {
                return null;
            }

            // Serialise the monthly deal-number count per creator.
            User::query()->whereKey($deal->creator_user_id)->lockForUpdate()->firstOrFail();

            $views = ClippingEarnings::countedViews($clipping, $now);
            $earnings = ClippingEarnings::earningsMinor($clipping, $now);

            $dealNumber = MonthlyDealCounter::nextNumberFor((int) $deal->creator_user_id, $now);
            $split = CommissionCalculator::fromConfig()->split($earnings, $dealNumber);

            $clipping->forceFill([
                'views_counted' => $views,
                'earned_amount_minor' => $earnings,
            ])->save();

            $deal->forceFill([
                'status' => 'in_hold',
                'amount_minor' => $earnings,
                'commission_minor' => $split->commissionMinor,
                'platform_cut_minor' => $split->commissionMinor,
                'cashback_minor' => $split->cashbackMinor,
                'creator_net_minor' => $split->creatorNetMinor,
                'approved_at' => $now,
                'payout_release_at' => DealTimeline::payoutReleaseAt($now),
            ])->save();

            $releaseAt = $deal->payout_release_at;

            foreach ($deal->escrowHolds as $hold) {
                $hold->forceFill(['release_at' => $releaseAt])->save();
            }

            if ($split->creatorNetMinor > 0) {
                Payout::create([
                    'deal_id' => $deal->id,
                    'user_id' => $deal->creator_user_id,
                    'amount_minor' => $split->creatorNetMinor,
                    'status' => 'queued',
                    'hold_release_at' => $releaseAt,
                ]);
            }

            $refundMinor = (int) $clipping->budget_minor - $earnings;

            if ($refundMinor > 0) {
                WalletLedgerEntry::record($deal->brand, 'refund', $refundMinor, $deal, $deal->reference);
            }

            return $deal->fresh();
        });
    }

    /** Posted deals whose window has ended. Used by `clipping:finalize-due`. */
    public static function dueForFinalize(?CarbonInterface $now = null)
    {
        $now = $now ?? now();

        return ClippingDeal::query()
            ->whereNotNull('posted_at')
            ->where('view_window_end', '<=', $now)
            ->where('fake_view_flagged', false)
            ->whereHas('deal', fn ($q) => $q->where('status', 'posted'))
            ->with('deal')
            ->get();
    }
}
