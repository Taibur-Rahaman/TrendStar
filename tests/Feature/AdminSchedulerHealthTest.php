<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Services\Ops\SchedulerHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * E2 (admin79 re-audit): read-only admin scheduler-health page listing
 * every scheduled job with its declared schedule and success/failure
 * heartbeats. Heartbeat state is seeded through the real storage
 * (scheduled_job_heartbeats), never by mocking the page.
 */
class AdminSchedulerHealthTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-14 10:00:00');
        $this->admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function heartbeat(string $job, ?string $success, ?string $failure = null, ?string $error = null): void
    {
        DB::table('scheduled_job_heartbeats')->insert([
            'job' => $job,
            'last_success_at' => $success,
            'last_failure_at' => $failure,
            'last_error' => $error,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, string> job => status, from the page's view data */
    private function statuses(): array
    {
        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.scheduler-health.index'));
        $response->assertOk();

        return collect($response->viewData('rows'))->mapWithKeys(fn ($r) => [$r['job'] => $r['status']])->all();
    }

    public function test_admin_sees_every_scheduled_job_with_schedule_and_heartbeats(): void
    {
        $this->heartbeat('trendstar:bio-recheck', '2026-12-14 00:00:00'); // daily, 10h old: healthy
        $this->heartbeat('trendstar:auto-approve-drafts', '2026-12-14 06:00:00'); // hourly, 4h old: stale
        $this->heartbeat('trendstar:health-check', '2026-12-13 03:00:00', '2026-12-14 03:00:00', 'command exited non-zero'); // latest is failure
        // trendstar:smart-match: no row at all — never recorded.

        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.scheduler-health.index'));

        $response->assertOk()
            ->assertSee('Scheduler health')
            ->assertSee('Daily 02:00 Asia/Dhaka') // smart-match / snapshot schedule label
            ->assertSee('Daily 03:00 Asia/Dhaka')
            ->assertSee('Hourly')
            ->assertSee('14 Dec 2026 00:00')
            ->assertSee('14 Dec 2026 03:00')
            ->assertSee('command exited non-zero')
            ->assertSee('Never recorded')
            ->assertSee('Healthy')
            ->assertSee('Stale')
            ->assertSee('Failed');

        foreach (array_keys(SchedulerHealth::EXPECTED_JOBS) as $job) {
            $response->assertSee($job);
        }
        $this->assertCount(count(SchedulerHealth::EXPECTED_JOBS), $response->viewData('rows'));

        $statuses = collect($response->viewData('rows'))->mapWithKeys(fn ($r) => [$r['job'] => $r['status']])->all();
        $this->assertSame('healthy', $statuses['trendstar:bio-recheck']);
        $this->assertSame('stale', $statuses['trendstar:auto-approve-drafts']);
        $this->assertSame('failed', $statuses['trendstar:health-check']);
        $this->assertSame('never', $statuses['trendstar:smart-match']);
    }

    public function test_status_rule_boundaries(): void
    {
        // Daily job: 25h59m old is healthy, exactly 26h old is stale.
        $this->heartbeat('trendstar:bio-recheck', '2026-12-13 08:01:00');
        $this->heartbeat('trendstar:reveal-reviews', '2026-12-13 08:00:00');
        // Hourly job: exactly 2h old is stale.
        $this->heartbeat('payouts:release-due', '2026-12-14 08:00:00');
        // Failure older than the last success: healthy, failure still shown.
        $this->heartbeat('clipping:finalize-due', '2026-12-14 00:00:00', '2026-12-13 00:00:00', 'old boom');
        // Failure with no success at all: failed, success never recorded.
        $this->heartbeat('trendstar:expire-subscriptions', null, '2026-12-14 01:45:00', 'command exited non-zero');

        $statuses = $this->statuses();

        $this->assertSame('healthy', $statuses['trendstar:bio-recheck']);
        $this->assertSame('stale', $statuses['trendstar:reveal-reviews']);
        $this->assertSame('stale', $statuses['payouts:release-due']);
        $this->assertSame('healthy', $statuses['clipping:finalize-due']);
        $this->assertSame('failed', $statuses['trendstar:expire-subscriptions']);
        $this->assertSame('never', $statuses['trendstar:token-expiry-reminders']);
    }

    public function test_schedule_labels_cover_exactly_the_expected_jobs(): void
    {
        $this->assertSame(
            array_keys(SchedulerHealth::EXPECTED_JOBS),
            array_keys(SchedulerHealth::SCHEDULE_LABELS)
        );
    }

    public function test_page_is_read_only(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.scheduler-health.index'))
            ->assertStatus(405);
    }

    public function test_guest_and_non_admin_cannot_see_the_page(): void
    {
        $this->get(route('admin.scheduler-health.index'))
            ->assertRedirect(route('admin.login'));

        $user = User::factory()->create();
        $this->actingAs($user)
            ->get(route('admin.scheduler-health.index'))
            ->assertRedirect(route('admin.login'));
    }
}
