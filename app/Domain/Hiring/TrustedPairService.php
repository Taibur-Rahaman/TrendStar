<?php

namespace App\Domain\Hiring;

use App\Domain\Deals\DealReference;
use App\Domain\Referral\ReferralLedgerService;
use App\Models\Deal;
use App\Models\DealDeliverable;
use App\Models\TrustedPair;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Trusted Pair: a brand + creator become "trusted" after 2 successful
 * deals together (config placeholder). forBrand() powers GET /my-creators
 * ("My Creators" list, trusted first). rebook() clones the old brief in
 * 1 tap: same title, amount, campaign and deliverables; fresh reference,
 * awaiting_escrow, source=rebook.
 */
final class TrustedPairService
{
    /** Count a completed deal toward the pair's trust. */
    public function recordSuccessfulDeal(Deal $deal): TrustedPair
    {
        $pair = TrustedPair::firstOrCreate([
            'brand_user_id' => $deal->brand_user_id,
            'creator_user_id' => $deal->creator_user_id,
        ]);

        $pair->increment('successful_deals');
        $pair->refresh();

        $required = (int) config('trendstar.trusted_pair.successful_deals_required');

        if ($pair->trusted_at === null && $pair->successful_deals >= $required) {
            $pair->forceFill(['trusted_at' => now()])->save();
        }

        return $pair->refresh();
    }

    public function isTrusted(int $brandUserId, int $creatorUserId): bool
    {
        $pair = TrustedPair::query()
            ->where('brand_user_id', $brandUserId)
            ->where('creator_user_id', $creatorUserId)
            ->first();

        return $pair !== null && $pair->isTrusted();
    }

    /** @return Collection<int, TrustedPair> Trusted pairs first, then by deal count. */
    public function forBrand(int $brandUserId): Collection
    {
        return TrustedPair::query()
            ->where('brand_user_id', $brandUserId)
            ->orderByRaw('trusted_at IS NULL')
            ->orderByDesc('successful_deals')
            ->get();
    }

    /** Clone the pair's latest deal as a fresh rebook. */
    public function rebook(TrustedPair $pair): Deal
    {
        $previous = Deal::query()
            ->where('brand_user_id', $pair->brand_user_id)
            ->where('creator_user_id', $pair->creator_user_id)
            ->orderByDesc('id')
            ->first();

        if ($previous === null) {
            throw new InvalidArgumentException('Cannot rebook a pair with no previous deal.');
        }

        $deal = Deal::create([
            'reference' => DealReference::generate(),
            'campaign_id' => $previous->campaign_id,
            'brand_user_id' => $previous->brand_user_id,
            'creator_user_id' => $previous->creator_user_id,
            'title' => $previous->title,
            'amount_minor' => $previous->amount_minor,
            'currency' => $previous->currency,
            'status' => 'awaiting_escrow',
            'source' => 'rebook',
        ]);

        // MERGE (Lane G INTEGRATION §7): freeze the brand's current referral
        // partners onto the rebooked deal.
        app(ReferralLedgerService::class)->snapshotPartners($deal);

        foreach ($previous->deliverables as $item) {
            DealDeliverable::create([
                'deal_id' => $deal->id,
                'title' => $item->title,
                'description' => $item->description,
                'status' => 'pending',
            ]);
        }

        return $deal;
    }
}
