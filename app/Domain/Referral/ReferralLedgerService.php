<?php

namespace App\Domain\Referral;

use App\Domain\Verification\PayoutMethodGate;
use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\Deal;
use App\Models\EnrollmentBonus;
use App\Models\ReferralClaim;
use App\Models\ReferralCode;
use App\Models\ReferralCodeUse;
use App\Models\ReferralLedger;
use App\Models\ReferralPartnerHistory;
use App\Models\ReferralPayout;
use App\Models\User;
use App\Support\DeadlockRetry;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use InvalidArgumentException;

/**
 * Referral codes, signup binding, deal snapshots, ledger finalisation,
 * partner reassignment, verified-claim activation and monthly payouts.
 *
 * The first-deal rate NEVER resets on a partner change: the deal
 * number comes from the BRAND's completed-deal count (its ledger
 * rows), never from a partner's tenure, so the first referrer earns
 * 10% only on the brand's first completed deal and 1% flat after that
 * (WS-6). Old ledger rows are never rewritten.
 *
 * Payouts are recording only (bKash/Nagad channel + external reference).
 * No gateway call is made anywhere in this lane.
 */
final class ReferralLedgerService
{
    /** Terminal deal states that finalise a ledger row. */
    public const TERMINAL_STATUSES = ['paid_out', 'completed'];

    public function __construct(
        private readonly ReferralService $referral,
    ) {}

    // ---------------------------------------------------------------- codes

    public function issueCode(User $user, ?string $displayName = null): ReferralCode
    {
        return DeadlockRetry::transaction(function () use ($user, $displayName) {
            // Lock the user row: simultaneous first issues for one
            // user (e.g. two claim activations for different brands)
            // serialise and return the one code, instead of the
            // loser hitting unique(user_id) and rolling back.
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $existing = ReferralCode::query()
                ->where('user_id', $user->id)
                ->where('status', ReferralCode::STATUS_ACTIVE)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            do {
                $code = $this->referral->generateCode($displayName ?? $user->name);
            } while (ReferralCode::query()->where('code', $code)->exists());

            return ReferralCode::create([
                'user_id' => $user->id,
                'code' => $code,
                'status' => ReferralCode::STATUS_ACTIVE,
            ]);
        });
    }

    public function findCode(string $code): ?ReferralCode
    {
        return ReferralCode::query()
            ->where('code', mb_strtoupper(trim($code)))
            ->where('status', ReferralCode::STATUS_ACTIVE)
            ->first();
    }

    // ------------------------------------------------------- signup binding

    /**
     * Called when a BrandProfile is first created (profiles lane — see
     * INTEGRATION.md §5). Binds the signup code's owner as the brand's
     * first referrer. Returns false when there is no code, the code is
     * invalid, or the same person already holds a place for this brand.
     */
    public function bindBrandFromSignup(BrandProfile $brand, ?string $code): bool
    {
        if ($code === null || trim($code) === '') {
            return false;
        }

        $brand->forceFill(['referred_by' => trim($code)])->save();

        $referralCode = $this->findCode($code);

        if ($referralCode === null) {
            return false;
        }

        return $this->bindFirstReferrer($brand, $referralCode->user);
    }

    /**
     * One-person-one-code: the same identity hash cannot hold two places
     * for the same brand. Returns false when blocked.
     */
    public function bindFirstReferrer(BrandProfile $brand, User $referrer): bool
    {
        $identityHash = ReferralService::identityHash(
            (int) $referrer->id,
            Phone::normalize($referrer->phone),
            $referrer->name,
        );

        return DeadlockRetry::transaction(function () use ($brand, $referrer, $identityHash) {
            // Lock the brand profile and run both guards from locked
            // state: the first verified claim wins, so a brand that
            // already has a first referrer is never displaced by a
            // simultaneous second bind/activation, and one identity
            // cannot take two places for the same brand.
            BrandProfile::query()->whereKey($brand->id)->lockForUpdate()->firstOrFail();
            $brand->refresh();

            if ($brand->current_first_referrer_user_id !== null
                || $this->identityAlreadyPlaced($brand, $identityHash)) {
                return false;
            }

            ReferralCodeUse::create([
                'referral_code_id' => $this->issueCode($referrer)->id,
                'brand_profile_id' => $brand->id,
                'identity_hash' => $identityHash,
                'role' => ReferralCodeUse::ROLE_FIRST,
            ]);

            $brand->forceFill([
                'current_first_referrer_user_id' => $referrer->id,
                'partner_since' => $brand->partner_since ?? now(),
            ])->save();

            return true;
        });
    }

    private function identityAlreadyPlaced(BrandProfile $brand, string $identityHash): bool
    {
        return ReferralCodeUse::query()
            ->where('brand_profile_id', $brand->id)
            ->where('identity_hash', $identityHash)
            ->exists();
    }

    // ------------------------------------------------------------ deal flow

    /** Snapshot the brand's current partners onto the deal at creation. */
    public function snapshotPartners(Deal $deal): void
    {
        $brand = BrandProfile::query()->where('user_id', $deal->brand_user_id)->first();

        if ($brand === null) {
            return;
        }

        $deal->forceFill([
            'referral_first_user_id' => $brand->current_first_referrer_user_id,
            'referral_position_user_id' => $brand->current_position_holder_user_id,
            'referral_snapshot' => [
                'brand_profile_id' => $brand->id,
                'first_user_id' => $brand->current_first_referrer_user_id,
                'position_user_id' => $brand->current_position_holder_user_id,
                'snapshot_at' => now()->toIso8601String(),
            ],
        ])->save();
    }

    /**
     * Finalise the ledger row when a deal reaches its terminal completed
     * state. Idempotent: a second call for the same deal returns the
     * existing row and writes nothing new.
     */
    public function recordCompletedDeal(Deal $deal): ?ReferralLedger
    {
        return DeadlockRetry::transaction(fn () => $this->recordCompletedDealLocked($deal));
    }

    private function recordCompletedDealLocked(Deal $deal): ?ReferralLedger
    {
        // Lock deal -> brand profile and re-read: simultaneous terminal
        // transitions of one deal, or of two deals of one brand, cannot
        // duplicate the ledger row (unique(deal_id) also backs this) or
        // both take the same brand deal number.
        Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
        $deal->refresh();

        if (! in_array($deal->status, self::TERMINAL_STATUSES, true)) {
            return null;
        }

        $existing = ReferralLedger::query()->where('deal_id', $deal->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        $brand = BrandProfile::query()->where('user_id', $deal->brand_user_id)->lockForUpdate()->first();

        if ($brand === null) {
            return null;
        }

        $dealNumber = $this->completedDealCount($brand) + 1;
        $firstUserId = $deal->referral_first_user_id ?? $brand->current_first_referrer_user_id;
        $positionUserId = $deal->referral_position_user_id ?? $brand->current_position_holder_user_id;

        // Same person in both tiers (legacy/manual data): pay the first
        // tier only; the position share stays unallocated platform profit.
        $samePersonBothTiers = $firstUserId !== null && (int) $firstUserId === (int) $positionUserId;

        $split = $this->referral->split(
            (int) $deal->amount_minor,
            $dealNumber,
            $firstUserId !== null,
            $positionUserId !== null && ! $samePersonBothTiers,
        );

        return DeadlockRetry::transaction(function () use ($deal, $brand, $dealNumber, $firstUserId, $positionUserId, $split) {
            $ledger = ReferralLedger::create([
                'deal_id' => $deal->id,
                'brand_profile_id' => $brand->id,
                'deal_number' => $dealNumber,
                'amount_minor' => (int) $deal->amount_minor,
                'currency' => $deal->currency ?? 'BDT',
                'first_referrer_user_id' => $firstUserId,
                'position_holder_user_id' => $positionUserId,
                'first_bps' => $split->firstBps,
                'position_bps' => $split->positionBps,
                'first_minor' => $split->firstMinor,
                'position_minor' => $split->positionMinor,
                'total_minor' => $split->totalMinor(),
                'platform_retained_minor' => $split->platformRetainedMinor(),
                // Legacy Lane B columns, kept for schema compatibility:
                // decay_deal_no is the deal number, decaying_rate_bps is
                // now the total allocated rate (first + position bps).
                // Set explicitly: with no tiers the total is 0, which the
                // model's empty()-based mirror would leave null.
                'decay_deal_no' => $dealNumber,
                'decaying_rate_bps' => $split->totalBps,
                'first_referrer_id' => $firstUserId,
                'first_referrer_share_minor' => $split->firstMinor,
                'first_referrer_rate_bps' => $split->firstBps,
                'position_holder_id' => $positionUserId,
                'position_holder_share_minor' => $split->positionMinor,
                'position_holder_rate_bps' => $split->positionBps,
                'total_referral_minor' => $split->totalMinor(),
                'status' => ReferralLedger::STATUS_PENDING,
                'finalised_at' => now(),
            ]);

            $this->maybeTriggerEnrollmentBonus($brand, $deal, $dealNumber, $firstUserId);

            return $ledger;
        });
    }

    /** The brand's completed-deal count, from its ledger rows. */
    public function completedDealCount(BrandProfile $brand): int
    {
        return ReferralLedger::query()->where('brand_profile_id', $brand->id)->count();
    }

    // ------------------------------------------------------ enrolment bonus

    /**
     * One-time, first referrer only, on the brand's first completed deal.
     * WS-6: the enrolment bonus is folded into that deal's 10% first-tier
     * share — there is no separate bonus. The row is still recorded for
     * compatibility with amount exactly 0 (hard-locked config), status
     * pending, and isPayable() false; it is never payable on its own.
     */
    private function maybeTriggerEnrollmentBonus(BrandProfile $brand, Deal $deal, int $dealNumber, ?int $firstUserId): void
    {
        if ($dealNumber !== 1 || $firstUserId === null) {
            return;
        }

        if (EnrollmentBonus::query()->where('brand_profile_id', $brand->id)->exists()) {
            return;
        }

        EnrollmentBonus::create([
            'brand_profile_id' => $brand->id,
            'referrer_user_id' => $firstUserId,
            'amount_minor' => (int) config('referral.enrollment_bonus_minor', 0),
            'currency' => $deal->currency ?? 'BDT',
            'status' => EnrollmentBonus::STATUS_PENDING,
            'triggered_deal_id' => $deal->id,
        ]);
    }

    // ------------------------------------------------- partner reassignment

    /**
     * Admin-only (the controller enforces the admin guard). The old
     * partner keeps everything already earned; a history row is written;
     * the rate is untouched because it follows the brand's deal count —
     * a partner change never resets the first-deal rate.
     * The new holder cannot be the same person as the first referrer.
     */
    public function reassignPositionHolder(BrandProfile $brand, User $newHolder, Admin $admin, ?string $reason = null): void
    {
        DeadlockRetry::transaction(function () use ($brand, $newHolder, $admin, $reason) {
            // Lock the brand profile and compute the first-referrer
            // identity from locked state: a reassign racing a claim
            // activation/bind serialises, so the same person cannot
            // end up holding both places, and simultaneous reassigns
            // record the true previous holder in history.
            BrandProfile::query()->whereKey($brand->id)->lockForUpdate()->firstOrFail();
            $brand->refresh();

            $firstIdentity = $brand->current_first_referrer_user_id !== null
                ? ReferralService::identityHash(
                    (int) $brand->current_first_referrer_user_id,
                    Phone::normalize(User::find($brand->current_first_referrer_user_id)?->phone),
                    (string) User::find($brand->current_first_referrer_user_id)?->name,
                )
                : null;

            $newIdentity = ReferralService::identityHash(
                (int) $newHolder->id,
                Phone::normalize($newHolder->phone),
                $newHolder->name,
            );

            if ($firstIdentity !== null && hash_equals($firstIdentity, $newIdentity)) {
                throw new InvalidArgumentException('One person cannot hold both places for the same brand.');
            }

            ReferralPartnerHistory::create([
                'brand_profile_id' => $brand->id,
                'partner_user_id' => $newHolder->id,
                'previous_partner_user_id' => $brand->current_position_holder_user_id,
                'changed_by_admin_id' => $admin->id,
                'reason' => $reason,
                'effective_from' => now(),
            ]);

            ReferralCodeUse::updateOrCreate(
                [
                    'brand_profile_id' => $brand->id,
                    'identity_hash' => ReferralService::identityHash(
                        (int) $newHolder->id,
                        Phone::normalize($newHolder->phone),
                        $newHolder->name,
                    ),
                ],
                [
                    'referral_code_id' => $this->issueCode($newHolder)->id,
                    'role' => ReferralCodeUse::ROLE_POSITION,
                ],
            );

            $brand->forceFill([
                'current_position_holder_user_id' => $newHolder->id,
                'partner_since' => now(),
            ])->save();
        });
    }

    // ------------------------------------------------------- verified claims

    /**
     * First verified claim wins: if the brand already has a first
     * referrer, the claim is verified but changes nothing.
     */
    public function activateVerifiedClaim(ReferralClaim $claim): bool
    {
        $brand = $claim->brandProfile->refresh();

        if ($brand->current_first_referrer_user_id !== null) {
            return false;
        }

        $claimant = $claim->claimant;

        return $this->bindFirstReferrer($brand, $claimant);
    }

    // -------------------------------------------------------------- payouts

    /**
     * Aggregate pending (unpaid) ledger rows for one calendar month (YYYY-MM)
     * into one payout row per payee. Safe to re-run: rows are created
     * once per user + period and totals are recomputed from the ledger.
     *
     * Referral payout hold (config/referral.php payout_hold_days, 7):
     * a finalised row becomes payable only once it is at least that
     * old. Rows still inside the hold are skipped here and picked up
     * by a later re-run of the same period once the hold has expired.
     *
     * @return EloquentCollection<int, ReferralPayout>
     */
    public function aggregateMonthlyPayouts(string $period): EloquentCollection
    {
        $start = $period.'-01 00:00:00';
        $end = date('Y-m-01 00:00:00', strtotime($period.'-01 +1 month'));
        $payableBefore = now()->subDays((int) config('referral.payout_hold_days', 7));

        $totals = ReferralLedger::query()
            ->where('status', ReferralLedger::STATUS_PENDING)
            ->where('finalised_at', '>=', $start)
            ->where('finalised_at', '<', $end)
            ->where('finalised_at', '<=', $payableBefore)
            ->get()
            ->flatMap(fn (ReferralLedger $ledger) => array_filter([
                [$ledger->first_referrer_user_id, $ledger->first_minor],
                [$ledger->position_holder_user_id, $ledger->position_minor],
            ], fn (array $pair) => $pair[0] !== null && $pair[1] > 0))
            ->groupBy(fn (array $pair) => $pair[0])
            ->map(fn ($pairs) => $pairs->sum(fn (array $pair) => $pair[1]));

        $payouts = new EloquentCollection;

        foreach ($totals as $userId => $totalMinor) {
            // Lock the payee's user row, then any existing payout row:
            // simultaneous aggregates for one payee serialise (instead of
            // one hitting unique(user_id, period_month)), and an
            // aggregate racing mark-paid re-reads the paid status under
            // the payout lock before writing.
            $payouts->push(DeadlockRetry::transaction(function () use ($userId, $period, $totalMinor) {
                User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

                $existing = ReferralPayout::query()
                    ->where('user_id', $userId)->where('period_month', $period)
                    ->lockForUpdate()->first();
                // A payout already marked paid must never be resurrected to
                // pending by re-running the aggregate for the same period —
                // that would make the same money payable a second time.
                if ($existing !== null && $existing->status === ReferralPayout::STATUS_PAID) {
                    return $existing;
                }

                return ReferralPayout::updateOrCreate(
                    ['user_id' => $userId, 'period_month' => $period],
                    ['total_minor' => $totalMinor, 'currency' => 'BDT', 'status' => ReferralPayout::STATUS_PENDING],
                );
            }));
        }

        return $payouts;
    }

    /** Record a payout as paid: channel + external reference only, no gateway call. */
    public function markPayoutPaid(ReferralPayout $payout, string $channel, ?string $externalReference, Admin $admin): ReferralPayout
    {
        return DeadlockRetry::transaction(function () use ($payout, $channel, $externalReference, $admin) {
            ReferralPayout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            $payout->refresh();

            if ($payout->status === ReferralPayout::STATUS_PAID) {
                throw new InvalidArgumentException('This payout was already marked paid.');
            }

            // #39: admin must not record a referral payout to an
            // unverified destination method.
            if (($reason = PayoutMethodGate::reasonForReferralPayout($payout)) !== null) {
                PayoutMethodGate::logBlocked('referral.mark_payout_paid', $reason, ['referral_payout_id' => $payout->id, 'user_id' => $payout->user_id]);
                throw new InvalidArgumentException($reason);
            }

            $payout->forceFill([
                'payout_channel' => $channel,
                'external_reference' => $externalReference,
                'status' => ReferralPayout::STATUS_PAID,
                'paid_at' => now(),
                'paid_by_admin_id' => $admin->id,
            ])->save();

            return $payout->refresh();
        });
    }
}
