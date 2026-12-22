<?php

namespace App\Domain\Referral;

use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\ReferralClaim;
use App\Models\User;
use App\Support\DeadlockRetry;
use App\Support\Phone;
use InvalidArgumentException;

/**
 * Claims: "I brought this brand to TrendStar." One claim per person per
 * brand, ever. Admin verifies by name/phone match (threshold 80; an
 * exact phone match scores 100) or by brand-owner confirmation.
 * The FIRST verified claim wins — later verified claims never displace
 * the partner the first one set.
 */
final class ClaimService
{
    public function __construct(
        private readonly ReferralLedgerService $ledger,
        private readonly SourceAttributionService $attribution,
    ) {}

    /**
     * Submit a claim. Idempotent per person per brand: a second claim
     * from the same identity returns the original claim.
     *
     * @param  array{claimant_name: string, claimant_phone?: ?string}  $data
     */
    public function submit(BrandProfile $brand, User $claimant, array $data): ReferralClaim
    {
        // Self-dealing guard: a claim says "I brought this brand here" —
        // the brand's own owner can never be its referrer. Without this,
        // an owner who named themself in their signup friend answer could
        // score an exact phone match, be verified, and collect the
        // referral share on their own deals.
        if ((int) $brand->user_id === (int) $claimant->id) {
            throw new InvalidArgumentException('You cannot claim your own brand.');
        }

        $phone = isset($data['claimant_phone']) ? Phone::normalize($data['claimant_phone']) : null;
        $identityHash = ReferralService::identityHash((int) $claimant->id, $phone, $data['claimant_name']);

        return DeadlockRetry::transaction(function () use ($brand, $claimant, $data, $phone, $identityHash) {
            // Lock the brand profile so a simultaneous double-submit
            // serialises on the existing-claim check and returns the
            // original claim, instead of the loser hitting
            // unique(brand_profile_id, claimant_identity_hash) as a 500.
            BrandProfile::query()->whereKey($brand->id)->lockForUpdate()->firstOrFail();

            $existing = ReferralClaim::query()
                ->where('brand_profile_id', $brand->id)
                ->where('claimant_identity_hash', $identityHash)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            return ReferralClaim::create([
                'brand_profile_id' => $brand->id,
                'claimant_user_id' => $claimant->id,
                'claimant_name' => $data['claimant_name'],
                'claimant_phone_hash' => $phone !== null ? hash('sha256', $phone) : null,
                'claimant_identity_hash' => $identityHash,
                'status' => ReferralClaim::STATUS_PENDING,
            ]);
        });
    }

    /**
     * Score a claim against the evidence on file: the brand owner's
     * "Where did you hear?" friend answers (name + hashed phone).
     * An exact phone match is 100; otherwise the best fuzzy name score.
     */
    public function score(ReferralClaim $claim): int
    {
        $brand = $claim->brandProfile;
        $best = 0;

        foreach ($this->attribution->friendAnswersForUser($brand->user) as $answer) {
            if ($claim->claimant_phone_hash !== null && $answer->friend_phone_hash !== null
                && hash_equals($answer->friend_phone_hash, $claim->claimant_phone_hash)) {
                return 100;
            }

            if ($answer->friend_name !== null) {
                $best = max($best, NameMatcher::score($claim->claimant_name, $answer->friend_name));
            }
        }

        return $best;
    }

    public function verify(ReferralClaim $claim, Admin $admin, bool $brandOwnerConfirmed = false): ReferralClaim
    {
        return DeadlockRetry::transaction(function () use ($claim, $admin, $brandOwnerConfirmed) {
            // Lock the claim and re-read its status: a verify racing
            // a reject (or a second verify) serialises — the loser
            // refuses on the decided status instead of flipping the
            // outcome or re-firing partner activation. Activation
            // runs inside the same transaction; it locks the brand
            // profile next (claim -> brand), so two different claims
            // for one brand cannot both win the first-referrer slot.
            ReferralClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $claim->refresh();

            // A decided claim stays decided: re-verifying a rejected claim (or
            // re-running a verified one) must not flip the outcome or re-fire
            // partner activation.
            if ($claim->status !== ReferralClaim::STATUS_PENDING) {
                throw new InvalidArgumentException('This claim was already decided.');
            }

            $score = $this->score($claim);
            $threshold = (int) config('referral.claim_score_threshold', 80);

            $claim->forceFill([
                'score' => $score,
                'verified_by_admin_id' => $admin->id,
                'verified_at' => now(),
                'status' => ($brandOwnerConfirmed || $score >= $threshold)
                    ? ReferralClaim::STATUS_VERIFIED
                    : ReferralClaim::STATUS_REJECTED,
            ])->save();

            if ($claim->status === ReferralClaim::STATUS_VERIFIED) {
                $this->ledger->activateVerifiedClaim($claim);
            }

            return $claim->refresh();
        });
    }

    public function reject(ReferralClaim $claim, Admin $admin): ReferralClaim
    {
        return DeadlockRetry::transaction(function () use ($claim, $admin) {
            ReferralClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $claim->refresh();

            if ($claim->status !== ReferralClaim::STATUS_PENDING) {
                throw new InvalidArgumentException('This claim was already decided.');
            }

            $claim->forceFill([
                'score' => $this->score($claim),
                'verified_by_admin_id' => $admin->id,
                'verified_at' => now(),
                'status' => ReferralClaim::STATUS_REJECTED,
            ])->save();

            return $claim->refresh();
        });
    }
}
