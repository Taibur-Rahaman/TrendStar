<?php

namespace App\Domain\Deals;

use App\Domain\Clipping\ClippingDealService;
use App\Domain\Referral\ReferralLedgerService;
use App\Models\CampaignApplication;
use App\Models\Deal;
use App\Models\User;
use App\Support\DeadlockRetry;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Hire an applicant: deal + add-ons + milestones + deliverables + deal chat.
 * Clipping campaigns delegate to ClippingDealService instead (WS-5C §5.11). */
final class HireService
{
    /**
     * @param  array<int, array{code: string, meta?: array}>  $addons
     */
    public function hire(CampaignApplication $application, array $addons = [], string $milestoneMode = 'full_upfront'): Deal
    {
        // Concurrency: lock the application (then campaign) and re-read
        // status inside the transaction, so two simultaneous hires of the
        // same application cannot both create a deal. Lock order is
        // application -> campaign -> brand user everywhere.
        return DeadlockRetry::transaction(fn () => $this->hireLocked($application, $addons, $milestoneMode));
    }

    private function hireLocked(CampaignApplication $application, array $addons, string $milestoneMode): Deal
    {
        CampaignApplication::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
        $application->refresh();
        $campaign = $application->campaign;
        \App\Models\Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
        $campaign->refresh();
        if (! $campaign->isOpen() && $application->status !== 'shortlisted') {
            // Hiring closes the campaign; a closed campaign cannot hire.
            if ($campaign->status !== 'open') {
                throw new InvalidArgumentException('Campaign is not open.');
            }
        }
        if (in_array($application->status, ['hired', 'rejected'], true)) {
            throw new InvalidArgumentException('This application can no longer be hired.');
        }

        if ($campaign->is_clipping) {
            // WS-5C §5.11: the campaign type determines the deal type. A
            // clipping campaign hires through the clipping flow (Deal
            // source=clipping + ClippingDeal row) — never a regular deal
            // with add-ons, milestones or deliverables. A clipping deal's
            // amount is the campaign budget, so add-ons cannot be honoured:
            // supplying any is rejected rather than silently dropped.
            // Milestone mode is ignored — clipping deals have no milestones.
            if ($addons !== []) {
                throw new InvalidArgumentException('Add-ons do not apply to clipping campaigns.');
            }

            return app(ClippingDealService::class)->hire($campaign, $application);
        }

        $baseMinor = (int) $application->quoted_rate_minor;
        $addonsMinor = AddonCatalog::totalFor($addons, $baseMinor);
        $totalMinor = $baseMinor + $addonsMinor;

        // Serialise hires by this brand so the first-deal guarantee
        // exists-check below cannot race a concurrent hire of the pair.
        User::query()->whereKey($campaign->user_id)->lockForUpdate()->firstOrFail();

        // Guarantee: ONLY the first deal of this brand<->creator pair (merge-locked reading).
        $guarantee = ! Deal::query()
            ->where('brand_user_id', $campaign->user_id)
            ->where('creator_user_id', $application->user_id)
            ->where('status', '!=', 'cancelled')
            ->exists();

        $reference = $this->uniqueReference();

        $deal = Deal::create([
            'reference' => $reference,
            'campaign_id' => $campaign->id,
            'brand_user_id' => $campaign->user_id,
            'creator_user_id' => $application->user_id,
            'title' => $campaign->title,
            'amount_minor' => $totalMinor,
            'currency' => $campaign->currency ?? 'BDT',
            'addons_amount_minor' => $addonsMinor,
            'milestone_mode' => $milestoneMode === 'split_50_50' ? 'split_50_50' : 'full_upfront',
            'guarantee_applies' => $guarantee,
            'status' => 'awaiting_escrow',
            'commission_minor' => 0,
            'platform_cut_minor' => 0, // standard name; commission_minor kept alongside
            'cashback_minor' => 0,
            'creator_net_minor' => 0,
        ]);

        // MERGE (Lane G INTEGRATION §7): freeze the brand's current referral
        // partners onto the deal. Later partner changes never rewrite it.
        app(ReferralLedgerService::class)->snapshotPartners($deal);

        foreach ($addons as $addon) {
            $deal->addons()->create([
                'code' => $addon['code'],
                'label' => AddonCatalog::labelFor($addon['code']),
                'amount_minor' => AddonCatalog::priceFor($addon['code'], $baseMinor, $addon['meta'] ?? []),
                'meta' => $addon['meta'] ?? null,
            ]);
        }

        if ($deal->milestone_mode === 'split_50_50') {
            $first = intdiv($totalMinor, 2);
            $deal->milestones()->createMany([
                ['title' => 'Milestone 1 — 50%', 'amount_minor' => $first, 'status' => 'pending', 'sort_order' => 1],
                ['title' => 'Milestone 2 — 50%', 'amount_minor' => $totalMinor - $first, 'status' => 'pending', 'sort_order' => 2],
            ]);
        }

        $deliverables = $campaign->deliverables ?? [];
        if ($deliverables === []) {
            $deliverables = ['1 Reel'];
        }
        foreach ($deliverables as $item) {
            $deal->deliverables()->create([
                'type' => is_string($item) ? mb_strtolower(preg_replace('/\d+\s*/', '', $item) ?: 'reel') : 'reel',
                'platform' => null,
                'quantity' => is_string($item) && preg_match('/^(\d+)/', $item, $m) ? (int) $m[1] : 1,
                'status' => 'pending',
            ]);
        }

        $deal->conversation()->create([]);

        $application->forceFill(['status' => 'hired'])->save();

        return $deal->fresh();
    }

    private function uniqueReference(): string
    {
        do {
            $ref = 'TS-'.Str::random(5);
            // Keep the reference numeric-looking like Brief 1's TS-20418 where possible.
            $ref = 'TS-'.random_int(10000, 99999);
        } while (Deal::query()->where('reference', $ref)->exists());

        return $ref;
    }
}
