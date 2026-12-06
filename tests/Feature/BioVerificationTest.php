<?php

namespace Tests\Feature;

use App\Domain\BioCode\BioCodeService;
use App\Models\BioVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BioVerificationTest extends TestCase
{
    use RefreshDatabase, CreatesLaneDFixtures;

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
