<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\ClippingDeal;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * E3 (admin79 re-audit): read-only admin visibility into the nightly
 * clipping automation on the existing clipping flags page — job
 * heartbeats, latest snapshot (views/source/time) vs counted views,
 * and hold / hold-check flag state. No new write actions.
 */
class AdminClippingVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
    }

    private function clippingDeal(array $dealOverrides = [], array $clippingOverrides = []): ClippingDeal
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b-'.uniqid().'@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c-'.uniqid().'@example.com', 'password' => 'secret123A']);

        $campaign = $brand->campaigns()->create([
            'title' => 'Clip this',
            'category' => 'food',
            'budget_min_minor' => 1_000_000,
            'budget_max_minor' => 1_000_000,
            'is_clipping' => true,
            'clipping_rate_per_1000_minor' => 1200,
        ]);

        $deal = Deal::create(array_merge([
            'reference' => 'TS-'.strtoupper(uniqid()),
            'campaign_id' => $campaign->id,
            'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id,
            'title' => 'Clip this',
            'source' => 'clipping',
            'amount_minor' => 1_000_000,
            'status' => 'in_hold',
            'approved_at' => '2026-12-10 10:00:00',
            'payout_release_at' => '2026-12-17 10:00:00',
        ], $dealOverrides));

        return ClippingDeal::create(array_merge([
            'deal_id' => $deal->id,
            'campaign_id' => $campaign->id,
            'rate_per_1000_minor' => 1200,
            'category' => 'food',
            'budget_minor' => 1_000_000,
            'posted_at' => '2026-12-06 10:00:00',
            'view_window_start' => '2026-12-06 10:00:00',
            'view_window_end' => CarbonImmutable::parse('2026-12-06 10:00:00')->addDays(30),
            'post_platform' => 'facebook',
            'views_counted' => 5000,
        ], $clippingOverrides));
    }

    public function test_admin_sees_automation_heartbeats_and_latest_reading_vs_counted(): void
    {
        DB::table('scheduled_job_heartbeats')->insert([
            ['job' => 'trendstar:refresh-clipping-views', 'last_success_at' => '2026-12-14 02:30:00', 'last_failure_at' => null, 'created_at' => now(), 'updated_at' => now()],
            ['job' => 'trendstar:clipping-hold-check', 'last_success_at' => '2026-12-14 02:45:00', 'last_failure_at' => '2026-12-13 02:45:00', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $clipping = $this->clippingDeal();
        $clipping->snapshots()->create(['views_total' => 4500, 'read_at' => '2026-12-11 10:00:00', 'source' => 'manual']);
        $clipping->snapshots()->create(['views_total' => 6200, 'total_video_views' => 7000, 'read_at' => '2026-12-13 02:30:00', 'source' => 'api']);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.clipping.flags'))
            ->assertOk()
            ->assertSee('Nightly automation')
            ->assertSee('trendstar:refresh-clipping-views')
            ->assertSee('trendstar:clipping-hold-check')
            ->assertSee('14 Dec 2026 02:30')
            ->assertSee('14 Dec 2026 02:45')
            ->assertSee('13 Dec 2026 02:45')
            // Counted 5,000; latest (API) reading 6,200 on 13 Dec; delta +1,200.
            ->assertSee('5,000')
            ->assertSee('6,200')
            ->assertSee('API · 13 Dec 2026 02:30')
            ->assertSee('Total video views 7,000')
            ->assertSee('+1,200')
            ->assertSee('2 reading(s)')
            ->assertSee('In hold until 17 Dec 2026 10:00')
            ->assertSee('No flag recorded');
    }

    public function test_view_drop_and_deletion_during_hold_are_shown(): void
    {
        $dropped = $this->clippingDeal([], ['fake_view_flagged' => true]);
        $dropped->snapshots()->create(['views_total' => 4100, 'read_at' => '2026-12-13 02:30:00', 'source' => 'api']);

        $deleted = $this->clippingDeal([], ['video_deleted_at' => '2026-12-12 09:00:00']);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.clipping.flags'))
            ->assertOk()
            // 4,100 latest vs 5,000 counted = -900, flagged.
            ->assertSee('-900')
            ->assertSee('Release blocked')
            ->assertSee('Video deleted')
            ->assertSee('During hold — release blocked')
            // No heartbeat rows seeded: honest empty state, no fake time.
            ->assertSee('Never recorded')
            // The deleted deal has no readings.
            ->assertSee('No readings yet');
    }

    public function test_empty_state_renders(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.clipping.flags'))
            ->assertOk()
            ->assertSee('Nightly automation')
            ->assertSee('Never recorded')
            ->assertSee('No clipping deals.');
    }

    public function test_guest_and_non_admin_cannot_see_the_page(): void
    {
        $this->clippingDeal();

        $this->get(route('admin.clipping.flags'))
            ->assertRedirect(route('admin.login'));

        $user = User::factory()->create();
        $this->actingAs($user)
            ->get(route('admin.clipping.flags'))
            ->assertRedirect(route('admin.login'));
    }
}
