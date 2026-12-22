<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * E4 (admin79 re-audit): read-only expiry visibility on the existing
 * admin subscriptions page — counts by status/plan, 7/30-day expiry
 * windows, cancel-at-period-end, recently expired, overdue-active,
 * and the trendstar:expire-subscriptions heartbeat. Display only:
 * no expire/renew/extend action, admin guard only.
 */
class AdminSubscriptionExpiryVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-14 10:00:00'));
        $this->admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
    }

    private function subscription(string $plan, string $status, Carbon $endsAt, bool $cancelAtPeriodEnd = false): Subscription
    {
        $user = User::factory()->create();

        return Subscription::create([
            'user_id' => $user->id,
            'plan' => $plan,
            'status' => $status,
            'starts_at' => $endsAt->copy()->subMonth(),
            'ends_at' => $endsAt,
            'cancel_at_period_end' => $cancelAtPeriodEnd,
        ]);
    }

    public function test_admin_sees_counts_windows_lists_and_heartbeat(): void
    {
        $now = now();
        $soon = $this->subscription('brand_pro', 'active', $now->copy()->addDays(3));
        $within30 = $this->subscription('creator_boost', 'active', $now->copy()->addDays(20), true);
        $laterCancel = $this->subscription('sponsor_premium', 'active', $now->copy()->addDays(60), true);
        $recentlyExpired = $this->subscription('brand_pro', 'expired', $now->copy()->subDays(5));
        $this->subscription('creator_boost', 'expired', $now->copy()->subDays(40));
        $this->subscription('brand_pro', 'cancelled', $now->copy()->subDay());
        $this->subscription('creator_boost', 'active', $now->copy()->subHours(2)); // overdue, awaiting job
        $this->subscription('sponsor_premium', 'past_due', $now->copy()->addDays(10));

        DB::table('scheduled_job_heartbeats')->insert([
            'job' => 'trendstar:expire-subscriptions',
            'last_success_at' => '2026-12-14 01:45:00',
            'last_failure_at' => '2026-12-13 01:45:00',
            'last_error' => 'command exited non-zero',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $before = DB::table('subscriptions')->orderBy('id')->get()->toArray();

        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.subscriptions.index'));

        $response->assertOk()
            ->assertSee('Expiry visibility (read-only)')
            ->assertSee('trendstar:expire-subscriptions')
            ->assertSee('14 Dec 2026 01:45')
            ->assertSee('13 Dec 2026 01:45')
            ->assertSee('command exited non-zero')
            ->assertSee('Expiring within 7 days')
            ->assertSee('Expiring within 30 days')
            ->assertSee('Recently expired (last 30 days)')
            ->assertDontSee('Never recorded');

        $expiry = $response->viewData('expiry');
        $this->assertSame(4, $expiry['by_status']['active']);
        $this->assertSame(2, $expiry['by_status']['expired']);
        $this->assertSame(1, $expiry['by_status']['cancelled']);
        $this->assertSame(1, $expiry['by_status']['past_due']);
        $this->assertSame(['brand_pro' => 3, 'creator_boost' => 3, 'sponsor_premium' => 2], $expiry['by_plan']);
        $this->assertSame(['brand_pro' => 1, 'creator_boost' => 2, 'sponsor_premium' => 1], $expiry['active_by_plan']);
        $this->assertSame(1, $expiry['expiring_7d_count']);
        $this->assertSame(2, $expiry['expiring_30d_count']);
        $this->assertSame(2, $expiry['cancel_at_period_end_count']);
        $this->assertSame(1, $expiry['recently_expired_count']);
        $this->assertSame(1, $expiry['overdue_active_count']);
        $this->assertSame([$soon->id, $within30->id], $expiry['expiring']->pluck('id')->all());
        $this->assertSame([$within30->id, $laterCancel->id], $expiry['cancel_at_period_end']->pluck('id')->all());
        $this->assertSame([$recentlyExpired->id], $expiry['recently_expired']->pluck('id')->all());
        $this->assertSame('2026-12-14 01:45:00', $expiry['heartbeat']['last_success_at']->format('Y-m-d H:i:s'));

        // Read-only: viewing the page changed no subscription row.
        $this->assertEquals($before, DB::table('subscriptions')->orderBy('id')->get()->toArray());
    }

    public function test_empty_state_and_never_recorded_heartbeat_are_honest(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.subscriptions.index'));

        $response->assertOk()
            ->assertSee('Expiry visibility (read-only)')
            ->assertSee('Never recorded')
            ->assertSee('No active subscriptions expire in the next 30 days.')
            ->assertSee('No active subscriptions are set to end at period end.')
            ->assertSee('No subscriptions expired in the last 30 days.');

        $expiry = $response->viewData('expiry');
        $this->assertSame(0, $expiry['expiring_7d_count']);
        $this->assertSame(0, $expiry['expiring_30d_count']);
        $this->assertSame(0, $expiry['cancel_at_period_end_count']);
        $this->assertSame(0, $expiry['recently_expired_count']);
        $this->assertSame(0, $expiry['overdue_active_count']);
        $this->assertNull($expiry['heartbeat']);
    }

    public function test_lists_are_limited_to_ten(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->subscription('brand_pro', 'active', now()->addDays($i), true);
        }

        $expiry = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.subscriptions.index'))
            ->assertOk()
            ->viewData('expiry');

        $this->assertSame(12, $expiry['expiring_30d_count']);
        $this->assertCount(10, $expiry['expiring']);
        $this->assertSame(12, $expiry['cancel_at_period_end_count']);
        $this->assertCount(10, $expiry['cancel_at_period_end']);
    }

    public function test_guest_and_non_admin_cannot_see_expiry_visibility(): void
    {
        $this->subscription('brand_pro', 'active', now()->addDays(3));

        $this->get(route('admin.subscriptions.index'))
            ->assertRedirect(route('admin.login'));

        $user = User::factory()->create();
        $this->actingAs($user)
            ->get(route('admin.subscriptions.index'))
            ->assertRedirect(route('admin.login'));
    }
}
