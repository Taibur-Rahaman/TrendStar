<?php

namespace App\Domain\LaneI;

use App\Domain\Deals\DealTimeline;
use App\Domain\Referral\ReferralLedgerService;
use App\Models\Deal;
use App\Models\LiveSession;
use App\Models\User;
use App\Support\DeadlockRetry;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Live Selling / Page Takeover.
 *
 * schedule() creates the session plus a `live_takeover` Deal on the escrow
 * rail (brand fee 0%, guarantee applies to the pair's first deal). The
 * creator is paid the flat fee; markEscrowed() is the seam where the
 * payments lane charges the brand — this lane only records the escrow.
 * Completing with a report is the brand's approval: it starts the 7-day
 * payout hold on the deal.
 *
 * No payment-gateway calls anywhere in this lane.
 */
final class LiveSessionService
{
    /**
     * @param  array{title: string, scheduled_at: CarbonInterface|string, products: array<int, array{name: string, price_minor?: int|null, url?: string|null}>, flat_fee_minor: int, affiliate_rate_percent?: int|null, promo_code?: string|null, takeover_instructions?: string|null}  $data
     */
    public function schedule(User $brand, User $creator, array $data): LiveSession
    {
        if ($brand->is($creator)) {
            throw new InvalidArgumentException('A brand cannot book a live session with itself.');
        }

        $flatFee = (int) $data['flat_fee_minor'];
        if ($flatFee < 0) {
            throw new InvalidArgumentException('Flat fee cannot be negative.');
        }

        $rate = $data['affiliate_rate_percent'] ?? null;
        if ($rate !== null && ($rate < 0 || $rate > 100)) {
            throw new InvalidArgumentException('Affiliate rate must be between 0 and 100.');
        }

        if (empty($data['products']) || ! is_array($data['products'])) {
            throw new InvalidArgumentException('A live session needs at least one product.');
        }

        $session = null;

        DeadlockRetry::transaction(function () use ($brand, $creator, $data, $flatFee, $rate, &$session) {
            // The flat fee is split at schedule time so the deal carries its
            // final numbers from the start; the hold starts on approval.
            $split = LaneIPayoutSplit::calculator()->split($flatFee, 1);

            $deal = new Deal;
            $deal->forceFill([
                'reference' => self::nextReference(),
                'brand_user_id' => $brand->id,
                'creator_user_id' => $creator->id,
                'title' => $data['title'],
                'amount_minor' => $flatFee,
                'currency' => config('trendstar.default_currency', 'BDT'),
                'commission_minor' => $split->commissionMinor,
                'platform_cut_minor' => $split->commissionMinor, // standard name; commission_minor kept alongside
                'cashback_minor' => 0, // cashback is decided at approval, by deal number that month
                'creator_net_minor' => $split->creatorNetMinor,
                'source' => 'live_takeover',
                'status' => 'awaiting_escrow',
            ])->save();

            // MERGE (Lane G INTEGRATION §7): freeze the brand's current referral
            // partners onto the deal.
            app(ReferralLedgerService::class)->snapshotPartners($deal);

            $session = new LiveSession;
            $session->forceFill([
                'deal_id' => $deal->id,
                'brand_user_id' => $brand->id,
                'creator_user_id' => $creator->id,
                'title' => $data['title'],
                'scheduled_at' => $data['scheduled_at'],
                'flat_fee_minor' => $flatFee,
                'currency' => config('trendstar.default_currency', 'BDT'),
                'affiliate_rate_percent' => $rate,
                'promo_code' => $data['promo_code'] ?? null,
                'takeover_instructions' => $data['takeover_instructions'] ?? null,
                'status' => 'scheduled',
            ])->save();

            foreach (array_values($data['products']) as $i => $product) {
                $session->products()->create([
                    'name' => $product['name'],
                    'price_minor' => $product['price_minor'] ?? null,
                    'url' => $product['url'] ?? null,
                    'sort_order' => $i,
                ]);
            }
        });

        return $session->fresh(['products', 'deal']);
    }

    /**
     * The brand's money is in escrow. Seam for the payments lane: it charges
     * the brand, then calls this. No gateway call happens here.
     */
    public function markEscrowed(LiveSession $session): LiveSession
    {
        return DeadlockRetry::transaction(function () use ($session) {
            // Lock session -> deal and re-read: a double-submit (or a
            // race with cancel) serialises instead of both applying.
            LiveSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $session->refresh();

            if ($session->status !== 'scheduled') {
                throw new InvalidArgumentException('Only a scheduled session can be marked escrowed.');
            }

            $deal = Deal::query()->whereKey($session->deal_id)->lockForUpdate()->firstOrFail();
            $session->setRelation('deal', $deal);

            $session->forceFill(['status' => 'escrowed'])->save();
            $deal->forceFill([
                'status' => 'escrowed',
                'funded_at' => now(),
            ])->save();

            return $session->fresh();
        });
    }

    public function start(LiveSession $session): LiveSession
    {
        return DeadlockRetry::transaction(function () use ($session) {
            LiveSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $session->refresh();

            if ($session->status !== 'escrowed') {
                throw new InvalidArgumentException('Only an escrowed session can go live.');
            }

            $session->forceFill(['status' => 'live', 'started_at' => now()])->save();

            return $session->fresh();
        });
    }

    /**
     * File the session report (views / comments / sales + notes). Completing
     * is the brand's approval of the session, so it starts the 7-day payout
     * hold on the deal and applies the cashback rule by deal number.
     */
    public function completeWithReport(LiveSession $session, int $views, int $comments, int $sales, ?string $notes = null): LiveSession
    {
        if ($views < 0 || $comments < 0 || $sales < 0) {
            throw new InvalidArgumentException('Report numbers cannot be negative.');
        }

        return DeadlockRetry::transaction(function () use ($session, $views, $comments, $sales, $notes) {
            // Lock session -> deal -> creator user and re-read: a
            // double-complete serialises (the loser refuses instead
            // of overwriting the report and re-approving the deal),
            // and the creator lock serialises the monthly deal-number
            // count behind the cashback split, as in finaliseApproval.
            LiveSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $session->refresh();

            if ($session->status !== 'live') {
                throw new InvalidArgumentException('Only a live session can complete with a report.');
            }

            $deal = Deal::query()->whereKey($session->deal_id)->lockForUpdate()->firstOrFail();
            $session->setRelation('deal', $deal);
            User::query()->whereKey($session->creator_user_id)->lockForUpdate()->firstOrFail();

            $now = now();
            $session->forceFill([
                'status' => 'completed',
                'completed_at' => $now,
                'report_views' => $views,
                'report_comments' => $comments,
                'report_sales' => $sales,
                'report_notes' => $notes,
            ])->save();

            // Approval: split by this creator's deal number this month, then hold 7 days.
            $split = LaneIPayoutSplit::split($session->flat_fee_minor, $session->creator_user_id, $now);
            $deal->forceFill([
                'status' => 'in_hold',
                'commission_minor' => $split->commissionMinor,
                'cashback_minor' => $split->cashbackMinor,
                'creator_net_minor' => $split->creatorNetMinor,
                'approved_at' => $now,
                'payout_release_at' => DealTimeline::payoutReleaseAt($now),
            ])->save();

            return $session->fresh();
        });
    }

    public function cancel(LiveSession $session): LiveSession
    {
        return DeadlockRetry::transaction(function () use ($session) {
            // Lock session -> deal and re-read: a cancel racing
            // completion serialises — whichever commits first wins,
            // the other refuses on the locked status.
            LiveSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $session->refresh();

            if (in_array($session->status, ['completed', 'cancelled'], true)) {
                throw new InvalidArgumentException('A completed or cancelled session cannot be cancelled.');
            }

            $deal = Deal::query()->whereKey($session->deal_id)->lockForUpdate()->firstOrFail();
            $session->setRelation('deal', $deal);

            $session->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
            $deal->forceFill(['status' => 'cancelled'])->save();

            return $session->fresh();
        });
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
