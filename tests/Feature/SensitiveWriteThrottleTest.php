<?php

namespace Tests\Feature;

use App\Domain\BioCode\BioCodeService;
use App\Models\BioVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sensitive-write throttle sweep: authenticated credential / money-identity
 * / code-issuance writes must 429 past their limit and work normally below
 * it. Each route has its own throttle key prefix, so buckets never share a
 * counter across routes; buckets key by the authenticated account (the auth middleware
 * sets the request user resolver to the guard's user, admin included).
 */
class SensitiveWriteThrottleTest extends TestCase
{
    use CreatesLaneDFixtures, RefreshDatabase;

    /** Run $call $limit times asserting no 429, then once more expecting 429. */
    private function assertThrottledAfter(int $limit, callable $call): void
    {
        for ($i = 1; $i <= $limit; $i++) {
            $response = $call($i);
            $this->assertNotSame(429, $response->getStatusCode(), "Request {$i} of {$limit} was throttled early.");
            $response->assertRedirect();
        }

        $call($limit + 1)->assertStatus(429);
    }

    private function bioRecord(int $creatorProfileId): BioVerification
    {
        return BioVerification::create([
            'creator_profile_id' => $creatorProfileId,
            'platform' => 'instagram',
            'handle' => '@danacreator',
            'method' => 'bio_code',
            'code_hash' => (new BioCodeService)->hashCode('TS-7K2Q9'),
            'status' => 'pending',
            'badge' => 'claimed',
            'checks_used' => 0,
            'expires_at' => now()->addMinutes(15),
        ]);
    }

    public function test_bio_code_issuance_is_throttled_per_user(): void
    {
        [$creatorUser] = $this->makeCreator();
        [$otherUser] = $this->makeCreator('Other Creator');

        $this->assertThrottledAfter(10, fn () => $this->actingAs($creatorUser)->post('/creator/bio', [
            'platform' => 'instagram', 'handle' => '@danacreator', 'method' => 'bio_code',
        ]));
        $this->assertSame(10, BioVerification::count());

        // A different user on the same IP has their own bucket.
        $this->actingAs($otherUser)->post('/creator/bio', [
            'platform' => 'instagram', 'handle' => '@other', 'method' => 'bio_code',
        ])->assertRedirect();
    }

    public function test_bio_code_check_is_throttled(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        $record = $this->bioRecord($creator->id);

        $this->assertThrottledAfter(10, fn () => $this->actingAs($creatorUser)
            ->post(route('creator.bio.check', $record)));
        $this->assertSame(10, $record->fresh()->checks_used);
    }

    public function test_bio_proof_submission_is_throttled_and_bucket_is_separate(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        $record = $this->bioRecord($creator->id);

        // Exhausting the issue bucket must not consume the proof bucket.
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($creatorUser)->post('/creator/bio', [
                'platform' => 'instagram', 'handle' => '@danacreator', 'method' => 'bio_code',
            ])->assertRedirect();
        }

        $this->assertThrottledAfter(10, fn () => $this->actingAs($creatorUser)
            ->post(route('creator.bio.proof', $record), [
                'method' => 'screenshot_manual', 'screenshot_path' => 'uploads/bio/shot.png',
            ]));
    }

    public function test_payout_method_save_is_throttled(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $deal = $this->makeDeal($brandUser, $creatorUser);

        $this->assertThrottledAfter(20, fn (int $i) => $this->actingAs($creatorUser)
            ->post(route('deals.payout.method', $deal), [
                'type' => 'bank', 'account_ref' => 'ACC-'.str_pad((string) $i, 8, '0', STR_PAD_LEFT),
            ]));
        $this->assertSame(20, $creatorUser->payoutMethods()->count());
    }

    public function test_payout_rail_update_is_throttled(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $deal = $this->makeDeal($brandUser, $creatorUser);

        $this->assertThrottledAfter(30, fn (int $i) => $this->actingAs($brandUser)
            ->patch(route('deals.payout.update', $deal), [
                'payout_method' => 'p2p', 'payout_channel' => 'wise',
                'account_reference' => 'WISE-'.$i, 'risk_acknowledged' => '1',
            ]));
    }

    public function test_referral_claim_submission_is_throttled(): void
    {
        $claimant = User::create([
            'name' => 'Claimant', 'email' => 'claimant@trendstar.test', 'password' => 'claimant-secret-1',
        ]);
        $brandProfileIds = [];
        for ($i = 1; $i <= 11; $i++) {
            [, $profile] = $this->makeBrand('Claim Brand '.$i);
            $brandProfileIds[] = $profile->id;
        }

        $this->assertThrottledAfter(10, fn (int $i) => $this->actingAs($claimant)
            ->post(route('referral.claims.store'), [
                'brand_profile_id' => $brandProfileIds[$i - 1],
                'claimant_name' => 'Claimant',
            ]));
    }

    public function test_source_attribution_submission_is_throttled(): void
    {
        $user = User::create([
            'name' => 'Answerer', 'email' => 'answerer@trendstar.test', 'password' => 'answerer-secret-1',
        ]);

        $this->assertThrottledAfter(30, fn () => $this->actingAs($user)
            ->post(route('referral.source.store'), [
                'context' => 'signup', 'source' => 'google',
            ]));
    }

    public function test_admin_creation_is_throttled(): void
    {
        $super = $this->makeAdmin(['email' => 'owner@trendstar.test', 'is_super' => true]);

        $this->assertThrottledAfter(10, fn (int $i) => $this->actingAs($super, 'admin')
            ->post(route('admin.admins.store'), [
                'name' => 'New '.$i, 'email' => "new{$i}@trendstar.test", 'password' => 'another-long-secret',
            ]));
    }

    public function test_admin_password_reset_is_throttled(): void
    {
        $super = $this->makeAdmin(['email' => 'owner@trendstar.test', 'is_super' => true]);
        $ops = $this->makeAdmin(['email' => 'ops@trendstar.test']);

        $this->assertThrottledAfter(10, fn (int $i) => $this->actingAs($super, 'admin')
            ->post(route('admin.admins.password', $ops->id), [
                'password' => 'brand-new-secret-'.$i, 'password_confirmation' => 'brand-new-secret-'.$i,
            ]));
    }

    public function test_admin_own_password_change_is_throttled_per_admin(): void
    {
        $admin = $this->makeAdmin(['email' => 'ops@trendstar.test']);

        // Wrong current password: the guessing surface. Each attempt below
        // the limit is processed (redirect with error), the 6th is 429.
        $this->assertThrottledAfter(5, fn () => $this->actingAs($admin, 'admin')
            ->post(route('admin.account.password'), [
                'current_password' => 'wrong-guess',
                'password' => 'brand-new-secret-1', 'password_confirmation' => 'brand-new-secret-1',
            ]));

        // A different admin on the same IP has their own bucket.
        $other = $this->makeAdmin(['email' => 'other@trendstar.test']);
        $this->actingAs($other, 'admin')
            ->post(route('admin.account.password'), [
                'current_password' => 'a-long-admin-secret',
                'password' => 'brand-new-secret-1', 'password_confirmation' => 'brand-new-secret-1',
            ])->assertRedirect();
    }
}
