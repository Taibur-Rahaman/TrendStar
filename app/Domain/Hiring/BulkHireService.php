<?php

namespace App\Domain\Hiring;

use App\Domain\Deals\DealReference;
use App\Domain\Referral\ReferralLedgerService;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\DealDeliverable;
use InvalidArgumentException;

/**
 * Bulk Hire: one campaign, one Deal per creator, with separate
 * deal_deliverables per creator. Each deal flows through the normal
 * escrow flow (starts awaiting_escrow). Fewer than the configured
 * minimum (5) creators is rejected.
 */
final class BulkHireService
{
    /**
     * @param  int[]  $creatorUserIds
     * @param  string[]  $deliverables
     * @return Deal[]
     */
    public function hire(Campaign $campaign, array $creatorUserIds, int $amountMinorPerCreator, array $deliverables = []): array
    {
        // WS-5C §5.11: bulk hire does not apply to clipping campaigns —
        // each clipping applicant is hired one by one through the clipping
        // flow (Deal source=clipping + ClippingDeal). Checked first, before
        // the minimum-creators check and before the is_bulk_hire flag is
        // set, so a rejected call leaves the campaign untouched.
        if ($campaign->is_clipping) {
            throw new InvalidArgumentException('Bulk hire does not apply to clipping campaigns — hire applicants one by one.');
        }

        $creatorUserIds = array_values(array_unique(array_map('intval', $creatorUserIds)));

        // Self-dealing guard (same rule as CampaignPolicy::apply — nobody
        // applies to their own campaign): the campaign owner must not be
        // in the hire list, or bulk hire creates a deal where the brand
        // funds, drafts, approves and pays itself. Checked before the
        // is_bulk_hire flag is set, so a rejected call leaves the
        // campaign untouched.
        if (in_array((int) $campaign->user_id, $creatorUserIds, true)) {
            throw new InvalidArgumentException('You cannot hire yourself for your own campaign.');
        }
        $minimum = (int) config('trendstar.bulk_hire.minimum_creators');

        if (count($creatorUserIds) < $minimum) {
            throw new InvalidArgumentException("Bulk hire needs at least {$minimum} creators.");
        }
        if ($amountMinorPerCreator < 0) {
            throw new InvalidArgumentException('Bulk hire amount cannot be negative.');
        }

        $items = $deliverables !== [] ? $deliverables : ($campaign->deliverables ?? []);

        $campaign->forceFill(['is_bulk_hire' => true])->save();

        $deals = [];
        foreach ($creatorUserIds as $creatorUserId) {
            $deal = Deal::create([
                'reference' => DealReference::generate(),
                'campaign_id' => $campaign->id,
                'brand_user_id' => $campaign->user_id,
                'creator_user_id' => $creatorUserId,
                'title' => $campaign->title,
                'amount_minor' => $amountMinorPerCreator,
                'currency' => $campaign->currency ?? config('trendstar.default_currency'),
                'status' => 'awaiting_escrow',
                'source' => 'bulk_hire',
            ]);

            // MERGE (Lane G INTEGRATION §7): freeze the brand's current referral
            // partners onto each bulk-hired deal.
            app(ReferralLedgerService::class)->snapshotPartners($deal);

            foreach ($items as $title) {
                DealDeliverable::create([
                    'deal_id' => $deal->id,
                    'title' => (string) $title,
                    'status' => 'pending',
                ]);
            }

            $deals[] = $deal;
        }

        return $deals;
    }
}
