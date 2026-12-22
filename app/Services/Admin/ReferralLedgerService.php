<?php

namespace App\Services\Admin;

use App\Domain\Referral\ReferralService;
use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\Deal;
use App\Models\ReferralLedger;
use App\Support\DeadlockRetry;
use Carbon\Carbon;

/**
 * Admin-side ledger snapshots. The money math is the ONE domain model
 * (App\Domain\Referral\ReferralService, WS-6) — this class only records
 * the snapshot row, mirroring every field the domain ledger writer sets
 * so both writers produce identical rows for the same deal.
 */
class ReferralLedgerService
{
    private ?ReferralService $referral;

    /**
     * No-arg construction stays valid (seeders/tests instantiate this
     * directly); the domain service is then built lazily from config so
     * admin cap overrides apply.
     */
    public function __construct(?ReferralService $referral = null)
    {
        $this->referral = $referral;
    }

    private function referral(): ReferralService
    {
        return $this->referral ??= ReferralService::fromConfig();
    }

    /**
     * Record the WS-6 split snapshot for one completed deal. This only
     * records the snapshot — no money moves from this table.
     */
    public function snapshotForDeal(Deal $deal, ?int $firstReferrerId, ?int $positionHolderId, int $completedDealNo): ReferralLedger
    {
        // Same person in both tiers (legacy/manual data): pay the first
        // tier only; the position share stays unallocated platform profit.
        $samePersonBothTiers = $firstReferrerId !== null && $firstReferrerId === $positionHolderId;

        $split = $this->referral()->split(
            (int) $deal->amount_minor,
            $completedDealNo,
            $firstReferrerId !== null,
            $positionHolderId !== null && ! $samePersonBothTiers,
        );

        return ReferralLedger::create([
            'deal_id' => $deal->id,
            'brand_profile_id' => BrandProfile::where('user_id', $deal->brand_user_id)->firstOrFail()->id,
            'deal_number' => $split->dealNumber,
            'amount_minor' => (int) $deal->amount_minor,
            'currency' => $deal->currency ?? 'BDT',
            'first_referrer_user_id' => $firstReferrerId,
            'position_holder_user_id' => $positionHolderId,
            'first_bps' => $split->firstBps,
            'position_bps' => $split->positionBps,
            'first_minor' => $split->firstMinor,
            'position_minor' => $split->positionMinor,
            'total_minor' => $split->totalMinor(),
            'platform_retained_minor' => $split->platformRetainedMinor(),
            // Legacy Lane B columns, kept for schema compatibility:
            // decay_deal_no is the deal number, decaying_rate_bps is now
            // the total allocated rate (first + position bps).
            'decay_deal_no' => $split->dealNumber,
            'decaying_rate_bps' => $split->totalBps,
            'first_referrer_id' => $firstReferrerId,
            'first_referrer_share_minor' => $split->firstMinor,
            'first_referrer_rate_bps' => $split->firstBps,
            'position_holder_id' => $positionHolderId,
            'position_holder_share_minor' => $split->positionMinor,
            'position_holder_rate_bps' => $split->positionBps,
            'total_referral_minor' => $split->totalMinor(),
            'status' => ReferralLedger::STATUS_PENDING,
            // The monthly-payout reader windows on finalised_at (when the
            // row was locked in), so a snapshot row must carry it too —
            // otherwise the reader would never see D-side rows.
            'finalised_at' => now(),
        ]);
    }

    /** Mark a ledger row paid (admin bookkeeping only — no payout is sent). */
    public function markPaid(ReferralLedger $row, Admin $admin): ReferralLedger
    {
        return DeadlockRetry::transaction(function () use ($row, $admin) {
            ReferralLedger::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();
            $row->refresh();

            if ($row->status === ReferralLedger::STATUS_PAID) {
                return $row->refresh();
            }

            $row->forceFill([
                'status' => ReferralLedger::STATUS_PAID,
                'paid_at' => Carbon::now(),
            ])->save();

            AdminAudit::log($admin, 'ledger.mark_paid', ReferralLedger::class, $row->id, [
                'status' => [ReferralLedger::STATUS_PENDING, ReferralLedger::STATUS_PAID],
            ]);

            return $row->refresh();
        });
    }
}
