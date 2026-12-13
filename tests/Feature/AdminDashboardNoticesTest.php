<?php

namespace Tests\Feature;

use App\Notifications\OpsHealthAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * WS-4 hands-off ops (G26): the admin dashboard "System notices" panel.
 *
 * Ops health alerts + the daily digest arrive via the existing database
 * notification channel; the admin dashboard lists the admin's unread
 * notices and can mark them all read.
 */
class AdminDashboardNoticesTest extends TestCase
{
    use RefreshDatabase;
    use CreatesLaneDFixtures;

    public function test_dashboard_shows_unread_system_notice(): void
    {
        $admin = $this->makeAdmin();
        $admin->notify(new OpsHealthAlert([
            'healthy' => false,
            'problems' => ['Scheduled job trendstar:refresh-clipping-views is stale: last success 2 days ago (expected every 26h).'],
            'failed_jobs' => 0,
            'log_errors_24h' => 0,
        ]));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('System notices')
            ->assertSee('Ops alert: 1 problem(s)')
            ->assertSee('trendstar:refresh-clipping-views');
    }

    public function test_dashboard_shows_empty_state_when_no_notices(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('System notices')
            ->assertSee('No unread notices.');
    }

    public function test_mark_all_read_clears_the_panel(): void
    {
        $admin = $this->makeAdmin();
        $admin->notify(new OpsHealthAlert([
            'healthy' => false,
            'problems' => ['Scheduled job payouts:release-due has never run successfully (no heartbeat).'],
            'failed_jobs' => 0,
            'log_errors_24h' => 0,
        ]));

        $this->assertSame(1, $admin->unreadNotifications()->count());

        $this->actingAs($admin, 'admin')
            ->post(route('admin.notifications.read'))
            ->assertRedirect(route('admin.dashboard'));

        $this->assertSame(0, $admin->fresh()->unreadNotifications()->count());

        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('No unread notices.')
            ->assertDontSee('payouts:release-due');
    }
}
