<?php

namespace App\Domain\Ugc;

use App\Domain\Deals\DealTimeline;
use App\Domain\Deals\MonthlyDealCounter;
use App\Domain\Money\CommissionCalculator;
use App\Domain\Referral\ReferralLedgerService;
use App\Models\Deal;
use App\Models\UgcLicense;
use App\Models\UgcListing;
use App\Models\User;
use App\Support\DeadlockRetry;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Instant UGC Library purchase (Brief 1 base, no gateway calls):
 *  Deal source=ugc_purchase (30% commission, 10% cashback from the
 *  creator's 2nd deal of the month — library sales count) + UgcLicense
 *  with file_delivered_at = now. Exclusive buy marks the listing sold.
 *  7-day payout hold starts at purchase.
 */
final class UgcPurchaseService
{
    public function buy(UgcListing $listing, User $brand, string $licenseType, ?CarbonInterface $now = null): UgcLicense
    {
        $now = $now ?? now();

        return DeadlockRetry::transaction(function () use ($listing, $brand, $licenseType, $now) {
            // Lock the listing and run every guard from locked state, so
            // simultaneous exclusive buys (or same-brand repeats) cannot
            // both create a deal + licence.
            UgcListing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $listing->refresh();

            if ($licenseType === 'exclusive' && ! $listing->hasExclusivePrice()) {
                throw new InvalidArgumentException('This listing is not offered with an exclusive licence.');
            }
            if ($listing->isSold()) {
                throw new InvalidArgumentException('This listing was already sold exclusively.');
            }
            if ((int) $listing->creator_user_id === (int) $brand->id) {
                throw new InvalidArgumentException('You cannot buy your own listing.');
            }
            // Double-submit guard: the same brand buying the same licence type
            // again would create a second deal + licence for rights it already
            // holds. (A different licence type is left alone.)
            if (UgcLicense::query()->where('ugc_listing_id', $listing->id)
                ->where('brand_user_id', $brand->id)
                ->where('license_type', $licenseType)->exists()) {
                throw new InvalidArgumentException('You already hold this licence for this listing.');
            }

            $priceMinor = $licenseType === 'exclusive'
                ? (int) $listing->exclusive_price_minor
                : (int) $listing->nonexclusive_price_minor;

            // Serialise the monthly deal-number count per creator.
            User::query()->whereKey($listing->creator_user_id)->lockForUpdate()->firstOrFail();

            $dealNumber = MonthlyDealCounter::nextNumberFor((int) $listing->creator_user_id, $now);
            $split = CommissionCalculator::fromConfig()->split($priceMinor, $dealNumber);

            $deal = Deal::create([
                'reference' => 'TS-'.Str::upper(Str::random(10)),
                'campaign_id' => null,
                'brand_user_id' => $brand->id,
                'creator_user_id' => $listing->creator_user_id,
                'title' => $listing->title,
                'source' => 'ugc_purchase',
                'amount_minor' => $priceMinor,
                'currency' => $listing->currency ?? config('trendstar.default_currency'),
                'commission_minor' => $split->commissionMinor,
                'platform_cut_minor' => $split->commissionMinor,
                'cashback_minor' => $split->cashbackMinor,
                'creator_net_minor' => $split->creatorNetMinor,
                'status' => 'in_hold',
                'funded_at' => $now,
                'approved_at' => $now,
                'payout_release_at' => DealTimeline::payoutReleaseAt($now),
            ]);

            // MERGE (Lane G INTEGRATION §7): freeze the brand's current referral
            // partners onto the deal.
            app(ReferralLedgerService::class)->snapshotPartners($deal);

            $license = UgcLicense::create([
                'deal_id' => $deal->id,
                'ugc_listing_id' => $listing->id,
                'brand_user_id' => $brand->id,
                'license_type' => $licenseType,
                'file_delivered_at' => $now,
            ]);

            // The download URL needs the licence id, so it is set after creation.
            $license->forceFill([
                'download_url' => route('ugc.download', $license),
            ])->save();

            if ($licenseType === 'exclusive') {
                $listing->forceFill(['status' => 'sold'])->save();
            }

            return $license->fresh();
        });
    }
}
