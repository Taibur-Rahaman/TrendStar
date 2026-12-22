<?php

namespace App\Services\BioCode;

use App\Domain\BioCode\BioCodeService;
use App\Models\Admin;
use App\Models\BioVerification;
use App\Models\CreatorProfile;
use App\Models\Payout;
use App\Models\User;
use App\Support\DeadlockRetry;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class BioVerificationService
{
    public function __construct(
        private readonly BioCodeService $codes = new BioCodeService,
        private readonly ApiBioChecker $apiChecker = new ApiBioChecker,
        private readonly ManualBioChecker $manualChecker = new ManualBioChecker,
    ) {}

    public static function fromConfig(): self
    {
        return new self(BioCodeService::fromConfig());
    }

    /**
     * Issue a one-time code. Returns the record plus the plain code — the
     * plain code is shown ONCE and never stored (only its SHA-256 hash).
     *
     * @return array{record: BioVerification, code: string}
     */
    public function issueCode(CreatorProfile $profile, string $platform, string $handle, string $method = 'bio_code'): array
    {
        $code = $this->codes->generateCode();
        $now = Carbon::now();

        $record = BioVerification::create([
            'creator_profile_id' => $profile->id,
            'platform' => $platform,
            'handle' => $handle,
            'method' => $method,
            'code_hash' => $this->codes->hashCode($code),
            'status' => 'pending',
            'badge' => 'claimed',
            'checks_used' => 0,
            'expires_at' => $now->copy()->addMinutes((int) config('trendstar.bio_code.validity_minutes', 15)),
        ]);

        return ['record' => $record, 'code' => $code];
    }

    /**
     * Creator presses "Check". Runs the API checker (Day 1: reports
     * not_configured) and counts the attempt against the 10-check limit.
     *
     * @return array{status: string, detail: string}
     */
    public function check(BioVerification $record): array
    {
        // First short transaction: lock the record and decide from
        // locked state whether a check may run, counting the attempt
        // against the 10-check limit atomically — simultaneous
        // "Check" presses serialise and cannot push checks_used past
        // the limit or resurrect a decided record.
        $gate = DeadlockRetry::transaction(function () use ($record) {
            BioVerification::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            $record->refresh();

            if ($record->status !== 'pending') {
                return ['status' => $record->status, 'detail' => 'This verification is no longer pending.'];
            }

            $expiresAt = DateTimeImmutable::createFromInterface($record->expires_at);
            if ($this->codes->isExpired($expiresAt)) {
                $record->forceFill(['status' => 'expired'])->save();

                return ['status' => 'expired', 'detail' => 'The code expired after 15 minutes. Issue a new code.'];
            }

            if (! $this->codes->canCheck((int) $record->checks_used, $expiresAt)) {
                $record->forceFill(['status' => 'failed'])->save();

                return ['status' => 'failed', 'detail' => 'The maximum of 10 checks was reached. Issue a new code.'];
            }

            $record->increment('checks_used');

            return null;
        });

        if ($gate !== null) {
            return $gate;
        }

        // The checker runs OUTSIDE any lock: today it reports
        // not_configured without a network call, but live polling is
        // the planned Day 2+ path and must never hold the row lock
        // across an external fetch.
        $result = $this->apiChecker->check($record->refresh());

        if ($result['status'] === 'verified') {
            // Second short transaction: only a still-pending record
            // is marked verified — an admin decision that landed
            // while the checker ran is never overwritten.
            DeadlockRetry::transaction(function () use ($record) {
                BioVerification::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
                $record->refresh();

                if ($record->status === 'pending') {
                    $this->markVerified($record, 'api');
                }
            });
        }

        return $result;
    }

    public function submitProof(BioVerification $record, string $method, ?string $screenshotPath = null): BioVerification
    {
        return DeadlockRetry::transaction(function () use ($record, $method, $screenshotPath) {
            // Lock + re-read so a proof submit racing an admin
            // decision serialises and preserves the locked
            // checked_via instead of a stale instance's.
            BioVerification::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            $record->refresh();

            $record->forceFill([
                'method' => $method,
                'screenshot_path' => $screenshotPath,
                'checked_via' => $method === 'screenshot_manual' ? 'screenshot_manual' : $record->checked_via,
            ])->save();

            return $record->refresh();
        });
    }

    public function verifyManually(BioVerification $record, Admin $admin, ?string $note = null): BioVerification
    {
        return DeadlockRetry::transaction(function () use ($record, $admin, $note) {
            // Lock record -> creator profile and re-read: a verify
            // racing a reject serialises (last admin action wins,
            // as sequentially — re-verifying a verified badge is
            // the re-check approval path and stays allowed), and
            // the profile badge moves in the same transaction.
            BioVerification::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            $record->refresh();
            CreatorProfile::query()->whereKey($record->creator_profile_id)->lockForUpdate()->first();

            $now = Carbon::now();

            $record->forceFill([
                'status' => 'verified',
                'badge' => 'verified_bio',
                'verified_at' => $now,
                'recheck_due_at' => $now->copy()->addDays((int) config('trendstar.bio_code.recheck_days', 90)),
                'checked_via' => $record->checked_via ?? 'manual',
                'checked_by_admin_id' => $admin->id,
                'admin_note' => $note,
            ])->save();

            CreatorProfile::where('id', $record->creator_profile_id)
                ->update(['verification' => 'bio_code']);

            return $record->refresh();
        });
    }

    public function reject(BioVerification $record, Admin $admin, string $reason): BioVerification
    {
        return DeadlockRetry::transaction(function () use ($record, $admin, $reason) {
            BioVerification::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            $record->refresh();

            $record->forceFill([
                'status' => 'failed',
                'checked_by_admin_id' => $admin->id,
                'admin_note' => $reason,
            ])->save();

            return $record->refresh();
        });
    }

    /** Expire stale pending codes. Returns how many were expired. */
    public function expireStale(): int
    {
        return BioVerification::where('status', 'pending')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);
    }

    /** Verified badges whose 90-day re-check is due. */
    public function dueForRecheck()
    {
        return BioVerification::where('status', 'verified')
            ->whereNotNull('recheck_due_at')
            ->where('recheck_due_at', '<=', now())
            ->with('creatorProfile.user')
            ->get();
    }

    /**
     * WS-4 (G34): the before-first-payout check. Creators with money about
     * to move — a queued or ready payout — who have NEVER had a bio
     * verification pass. Creators with a verified badge (even one whose
     * 90-day re-check is overdue) are excluded: they are covered by
     * dueForRecheck(), not double-notified here.
     *
     * @return Collection<int, User>
     */
    public function dueForFirstPayoutCheck(): Collection
    {
        $userIds = Payout::query()
            ->whereIn('status', ['queued', 'ready'])
            ->distinct()
            ->pluck('user_id');

        if ($userIds->isEmpty()) {
            return collect();
        }

        $verifiedProfileIds = BioVerification::query()
            ->where('status', 'verified')
            ->distinct()
            ->pluck('creator_profile_id');

        return CreatorProfile::query()
            ->whereIn('user_id', $userIds)
            ->whereNotIn('id', $verifiedProfileIds)
            ->with('user')
            ->get()
            ->map(fn (CreatorProfile $profile) => $profile->user)
            ->filter()
            ->values();
    }

    private function markVerified(BioVerification $record, string $via): void
    {
        $now = Carbon::now();
        $record->forceFill([
            'status' => 'verified',
            'badge' => 'verified_bio',
            'verified_at' => $now,
            'recheck_due_at' => $now->copy()->addDays((int) config('trendstar.bio_code.recheck_days', 90)),
            'checked_via' => $via,
        ])->save();
    }
}
