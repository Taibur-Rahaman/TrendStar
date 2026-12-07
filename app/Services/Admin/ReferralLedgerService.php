<?php

namespace App\Services\Admin;

use App\Domain\Money\ReferralSplit;
use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\Deal;
use App\Models\ReferralLedger;
use Carbon\Carbon;

class ReferralLedgerService
{
    /**
     * Record the locked split snapshot for one completed deal. Day 1 only
     * records the snapshot — no money moves from this table.
     */
    public function snapshotForDeal(Deal $deal, ?int $firstReferrerId, ?int $positionHolderId, int $completedDealNo): ReferralLedger
    {
        $split = ReferralSplit::split(
            (int) $deal->amount_minor,
            $completedDealNo,
            $firstReferrerId !== null,
            $positionHolderId !== null,
        );

        return ReferralLedger::create([
            'deal_id' => $deal->id,
            'brand_profile_id' => BrandProfile::where('user_id', $deal->brand_user_id)->firstOrFail()->id,
            'decay_deal_no' => $split->decayDealNo,
            'decaying_rate_bps' => $split->decayingRateBps,
            'first_referrer_id' => $firstReferrerId,
            'first_referrer_share_minor' => $split->firstReferrerShareMinor,
            'first_referrer_rate_bps' => $split->firstReferrerRateBps,
            'position_holder_id' => $positionHolderId,
            'position_holder_share_minor' => $split->positionHolderShareMinor,
            'position_holder_rate_bps' => $split->positionHolderRateBps,
            'total_referral_minor' => $split->totalMinor,
            'currency' => $deal->currency ?? 'BDT',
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
        $row->forceFill([
            'status' => ReferralLedger::STATUS_PAID,
            'paid_at' => Carbon::now(),
        ])->save();

        AdminAudit::log($admin, 'ledger.mark_paid', ReferralLedger::class, $row->id, [
            'status' => [ReferralLedger::STATUS_PENDING, ReferralLedger::STATUS_PAID],
        ]);

        return $row->refresh();
    }
}
