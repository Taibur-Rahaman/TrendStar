<?php

namespace Tests\Feature;

use App\Domain\BioCode\BioCodeService;
use App\Models\BioVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BioVerificationTest extends TestCase
{
    use CreatesLaneDFixtures, RefreshDatabase;

    public function test_creator_issues_a_code_and_only_the_hash_is_stored(): void
    {
        [$creatorUser] = $this->makeCreator();

        $response = $this->actingAs($creatorUser)->post('/creator/bio', [
            'platform' => 'instagram',
            'handle' => '@danacreator',
            'method' => 'bio_code',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('bio_code');
        $code = $response->getSession()->get('bio_code');

        $this->assertMatchesRegularExpression('/^TS-[A-Z2-9]{5}$/', $code);
        $this->assertDatabaseHas('bio_verifications', [
            'platform' => 'instagram',
            'handle' => '@danacreator',
            'status' => 'pending',
            'badge' => 'claimed',
            'code_hash' => (new BioCodeService)->hashCode($code),
            'checks_used' => 0,
        ]);
        $this->assertDatabaseMissing('bio_verifications', ['code_hash' => $code]);
        $record = BioVerification::first();
        $this->assertTrue($record->expires_at->diffInMinutes(now()) <= 16);
        $this->assertSame(10, $record->checksRemaining());
    }

    public function test_creator_without_a_profile_is_told_to_create_one(): void
    {
        $user = $this->makeBrand()[0];
        // A brand account has no creator profile.
        $this->actingAs($user)->get('/creator/bio')
            ->assertOk()
            ->assertSee('Create a creator profile first');
    }

    public function test_check_reports_not_configured_and_counts_the_attempt(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        $record = BioVerification::create([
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

        $this->actingAs($creatorUser)->post(route('creator.bio.check', $record))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('bio_verifications', [
            'id' => $record->id, 'status' => 'pending', 'checks_used' => 1,
        ]);
    }

    public function test_admin_manually_verifies_and_sets_the_90_day_recheck(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        $record = BioVerification::create([
            'creator_profile_id' => $creator->id,
            'platform' => 'instagram',
            'handle' => '@danacreator',
            'method' => 'screenshot_manual',
            'code_hash' => (new BioCodeService)->hashCode('TS-7K2Q9'),
            'status' => 'pending',
            'badge' => 'claimed',
            'checks_used' => 0,
            'screenshot_path' => 'uploads/bio/shot.png',
            'expires_at' => now()->addMinutes(15),
        ]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.bio.verify', $record), ['note' => 'Screenshot shows handle and code.'])
            ->assertRedirect(route('admin.bio.index'));

        $record->refresh();
        $this->assertSame('verified', $record->status);
        $this->assertSame('verified_bio', $record->badge);
        $this->assertSame($admin->id, $record->checked_by_admin_id);
        $this->assertNotNull($record->verified_at);
        $this->assertEquals(now()->addDays(90)->startOfDay(), $record->recheck_due_at->startOfDay());
        $this->assertSame('bio_code', $creator->fresh()->verification);

        // The creator now sees the "Verified by Bio Code" badge.
        $this->actingAs($creatorUser)->get('/creator/bio')->assertOk()->assertSee('Verified by Bio Code');
    }

    public function test_badge_label_follows_status_not_the_badge_claim(): void
    {
        // A fresh record is status=pending + badge=claimed: the pill must
        // read "Pending", never "Claimed". 'connected' is never assigned
        // to a BioVerification, so it has no label arm.
        $this->assertSame('Pending', (new BioVerification(['status' => 'pending', 'badge' => 'claimed']))->badgeLabel());
        $this->assertSame('Verified by Bio Code', (new BioVerification(['status' => 'verified', 'badge' => 'verified_bio']))->badgeLabel());
        $this->assertSame('Failed', (new BioVerification(['status' => 'failed', 'badge' => 'claimed']))->badgeLabel());
        $this->assertSame('Expired', (new BioVerification(['status' => 'expired', 'badge' => 'claimed']))->badgeLabel());
        $this->assertSame('Revoked', (new BioVerification(['status' => 'revoked', 'badge' => 'claimed']))->badgeLabel());
    }

    public function test_pending_record_shows_one_consistent_status_on_the_list(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        BioVerification::create([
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

        $this->actingAs($creatorUser)->get('/creator/bio')
            ->assertOk()
            ->assertSee('Pending')
            ->assertDontSee('Claimed');
    }

    public function test_show_renders_only_the_single_record(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        $record = BioVerification::create([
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
        BioVerification::create([
            'creator_profile_id' => $creator->id,
            'platform' => 'tiktok',
            'handle' => '@danatiktok',
            'method' => 'bio_code',
            'code_hash' => (new BioCodeService)->hashCode('TS-3M8ZX'),
            'status' => 'pending',
            'badge' => 'claimed',
            'checks_used' => 0,
            'expires_at' => now()->addMinutes(15),
        ]);

        $this->actingAs($creatorUser)->get(route('creator.bio.show', $record))
            ->assertOk()
            ->assertSee('@danacreator')
            ->assertSee('Pending')
            ->assertSee('Check now')
            ->assertSee('Back to all verifications')
            ->assertDontSee('Claimed')
            ->assertDontSee('@danatiktok')
            ->assertDontSee('Get a code')
            ->assertDontSee('Your verifications')
            ->assertDontSee('Connected accounts');
    }

    public function test_show_forbids_another_creators_record(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        $record = BioVerification::create([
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
        [$otherUser] = $this->makeCreator('Evan Creator');

        $this->actingAs($otherUser)->get(route('creator.bio.show', $record))
            ->assertForbidden();
    }

    public function test_verified_record_shows_verified_by_bio_code_on_show(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        $record = BioVerification::create([
            'creator_profile_id' => $creator->id,
            'platform' => 'instagram',
            'handle' => '@danacreator',
            'method' => 'bio_code',
            'code_hash' => (new BioCodeService)->hashCode('TS-7K2Q9'),
            'status' => 'verified',
            'badge' => 'verified_bio',
            'checks_used' => 1,
            'verified_at' => now(),
            'expires_at' => now()->addMinutes(15),
        ]);

        $this->actingAs($creatorUser)->get(route('creator.bio.show', $record))
            ->assertOk()
            ->assertSee('Verified by Bio Code')
            ->assertDontSee('Claimed')
            ->assertDontSee('Check now');
    }

    public function test_expired_code_is_marked_expired_by_the_recheck_command(): void
    {
        [$creatorUser, $creator] = $this->makeCreator();
        BioVerification::create([
            'creator_profile_id' => $creator->id,
            'platform' => 'tiktok',
            'handle' => '@danacreator',
            'method' => 'bio_code',
            'code_hash' => (new BioCodeService)->hashCode('TS-3M8ZX'),
            'status' => 'pending',
            'badge' => 'claimed',
            'checks_used' => 0,
            'expires_at' => now()->subMinute(),
        ]);

        $this->artisan('trendstar:bio-recheck')->assertExitCode(0);

        $this->assertDatabaseHas('bio_verifications', ['platform' => 'tiktok', 'status' => 'expired']);
    }
}
