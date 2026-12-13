<?php

namespace Tests\Feature;

use App\Models\BioVerification;
use App\Models\Payout;
use App\Notifications\BioFirstPayoutCheck;
use App\Notifications\BioRecheckDue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * WS-4 hands-off ops (G34): the daily `trendstar:bio-recheck` job.
 *
 * It already ran the 90-day re-check; WS-4 adds the before-first-payout
 * check on the same schedule, reusing BioVerificationService. The job
 * notifies — it does not block the payout release (a blocking gate is a
 * separate owner decision).
 */
class BioRecheckCommandTest extends TestCase
{
    use RefreshDatabase;
    use CreatesLaneDFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function makeVerifiedBio(int $creatorProfileId, ?string $recheckDueAt): BioVerification
    {
        $record = BioVerification::create([
            'creator_profile_id' => $creatorProfileId,
            'platform' => 'instagram',
            'handle' => '@danacreator',
            'method' => 'bio_code',
            'code_hash' => 'test-hash',
            'status' => 'pending',
            'badge' => 'claimed',
            'checks_used' => 0,
            'expires_at' => now()->addMinutes(15),
        ]);

        $record->forceFill([
            'status' => 'verified',
            'badge' => 'verified_bio',
            'verified_at' => now()->subDays(100),
            'recheck_due_at' => $recheckDueAt,
        ])->save();

        return $record->fresh();
    }

    private function makeQueuedPayout(int $dealId, int $creatorUserId): Payout
    {
        return Payout::create([
            'deal_id' => $dealId,
            'user_id' => $creatorUserId,
            'amount_minor' => 700000,
            'status' => 'queued',
            'hold_release_at' => now()->addDays(7),
        ]);
    }

    public function test_90_day_recheck_notifies_creator_when_due(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        $this->makeVerifiedBio($creator->id, now()->subDay()->toDateTimeString());

        $this->artisan('trendstar:bio-recheck')->assertOk()
            ->expectsOutputToContain('Notified 1 creator(s) about a due bio re-check.');

        Notification::assertSentTo($creatorUser, BioRecheckDue::class);
    }

    public function test_90_day_recheck_does_not_notify_when_not_due(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        $this->makeVerifiedBio($creator->id, now()->addDays(10)->toDateTimeString());

        $this->artisan('trendstar:bio-recheck')->assertOk()
            ->expectsOutputToContain('Notified 0 creator(s) about a due bio re-check.');

        Notification::assertNotSentTo($creatorUser, BioRecheckDue::class);
    }

    public function test_first_payout_check_notifies_creator_with_no_passed_bio(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);
        $this->makeQueuedPayout($deal->id, $creatorUser->id);

        $this->artisan('trendstar:bio-recheck')->assertOk()
            ->expectsOutputToContain('Notified 1 creator(s) about the bio check before their first payout.');

        Notification::assertSentTo($creatorUser, BioFirstPayoutCheck::class);
    }

    public function test_first_payout_check_skips_creator_with_a_passed_bio(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser, $creator] = $this->makeCreator();
        $this->makeVerifiedBio($creator->id, now()->addDays(10)->toDateTimeString());
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);
        $this->makeQueuedPayout($deal->id, $creatorUser->id);

        $this->artisan('trendstar:bio-recheck')->assertOk()
            ->expectsOutputToContain('Notified 0 creator(s) about the bio check before their first payout.');

        Notification::assertNotSentTo($creatorUser, BioFirstPayoutCheck::class);
    }

    public function test_first_payout_check_notifies_when_bio_is_only_pending(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser, $creator] = $this->makeCreator();
        BioVerification::create([
            'creator_profile_id' => $creator->id,
            'platform' => 'instagram',
            'handle' => '@danacreator',
            'method' => 'bio_code',
            'code_hash' => 'test-hash',
            'status' => 'pending',
            'badge' => 'claimed',
            'checks_used' => 0,
            'expires_at' => now()->addMinutes(15),
        ]);
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);
        $this->makeQueuedPayout($deal->id, $creatorUser->id);

        $this->artisan('trendstar:bio-recheck')->assertOk();

        Notification::assertSentTo($creatorUser, BioFirstPayoutCheck::class);
    }

    public function test_first_payout_check_skips_creator_with_no_payout(): void
    {
        [$creatorUser] = $this->makeCreator();

        $this->artisan('trendstar:bio-recheck')->assertOk()
            ->expectsOutputToContain('Notified 0 creator(s) about the bio check before their first payout.');

        Notification::assertNotSentTo($creatorUser, BioFirstPayoutCheck::class);
    }
}
