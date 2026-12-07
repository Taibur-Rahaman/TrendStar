<?php

namespace Tests\Feature;

use App\Domain\BioCode\BioCodeService;
use App\Models\BioVerification;
use App\Models\CreatorProfile;
use App\Models\PayoutMethod;
use App\Models\PhoneVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminVerificationQueueTest extends TestCase
{
    use CreatesLaneDFixtures, RefreshDatabase;

    private function makePendingBio(): BioVerification
    {
        [$creatorUser, $creator] = $this->makeCreator();

        return BioVerification::create([
            'creator_profile_id' => $creator->id,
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

    public function test_guest_is_redirected_from_the_queue(): void
    {
        $this->get('/admin/verification')->assertRedirect('/admin/login');
    }

    public function test_admin_sees_pending_bio_checks_in_the_queue(): void
    {
        $this->makePendingBio();
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')->get('/admin/verification')
            ->assertOk()
            ->assertSee('@danacreator')
            ->assertSee('Verification queue');
    }

    public function test_admin_approves_a_bio_check_and_it_is_audited(): void
    {
        $record = $this->makePendingBio();
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.verification.approve'), ['type' => 'bio', 'id' => $record->id])
            ->assertRedirect(route('admin.verification.index'));

        $this->assertDatabaseHas('bio_verifications', ['id' => $record->id, 'status' => 'verified', 'badge' => 'verified_bio']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'verification.approve', 'target_id' => $record->id, 'target_type' => BioVerification::class]);
        $this->assertSame('bio_code', CreatorProfile::where('id', $record->creator_profile_id)->value('verification'));
    }

    public function test_rejection_requires_a_reason(): void
    {
        $record = $this->makePendingBio();
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.verification.reject'), ['type' => 'bio', 'id' => $record->id])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.verification.reject'), ['type' => 'bio', 'id' => $record->id, 'reason' => 'Code not visible in bio.'])
            ->assertRedirect(route('admin.verification.index'));

        $this->assertDatabaseHas('bio_verifications', ['id' => $record->id, 'status' => 'failed']);
    }

    public function test_admin_approves_a_phone_verification(): void
    {
        [$creatorUser] = $this->makeCreator();
        $phone = PhoneVerification::create([
            'user_id' => $creatorUser->id,
            'channel' => 'phone',
            'phone' => '01712345678',
            'status' => 'sent',
        ]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.verification.approve'), ['type' => 'phone', 'id' => $phone->id])
            ->assertRedirect(route('admin.verification.index'));

        $this->assertDatabaseHas('phone_verifications', ['id' => $phone->id, 'status' => 'verified']);
        $this->assertNotNull($phone->fresh()->verified_at);
    }

    public function test_admin_approves_a_payout_method(): void
    {
        [$creatorUser] = $this->makeCreator();
        $payout = PayoutMethod::create([
            'user_id' => $creatorUser->id,
            'type' => 'bkash',
            'label' => 'Personal bKash',
            'account_ref' => '01712345678',
            'account_ref_hash' => PayoutMethod::hashRef('01712345678'),
            'currency' => 'BDT',
        ]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.verification.approve'), ['type' => 'payout', 'id' => $payout->id])
            ->assertRedirect(route('admin.verification.index'));

        $this->assertDatabaseHas('payout_methods', ['id' => $payout->id, 'is_verified' => true]);
        $this->assertNotNull($payout->fresh()->verified_at);
    }
}
