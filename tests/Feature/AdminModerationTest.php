<?php

namespace Tests\Feature;

use App\Domain\Deals\PayoutRelease;
use App\Domain\Payments\EscrowService;
use App\Enums\Mode;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\Campaign;
use App\Models\Payout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/** Brief 8a #70-73: user list, ban / suspend / hold, enforcement and undo. */
class AdminModerationTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::firstOrCreate(['email' => 'ops@trendstar.test'], ['name' => 'Ops', 'password' => 'a-long-admin-secret']);
    }

    private function moderate(User $user, string $action, ?int $days = null): void
    {
        $this->actingAs($this->admin(), 'admin')
            ->post(route('admin.users.moderate', $user), array_filter(['action' => $action, 'reason' => 'Test reason', 'days' => $days]))
            ->assertRedirect(route('admin.users.show', $user));

        $this->backToWebGuard();
    }

    /** actingAs(..., 'admin') makes "admin" the default guard; put "web" back for the user-side requests. */
    private function backToWebGuard(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
    }

    public function test_admin_can_list_search_and_view_users(): void
    {
        $this->makeUser('Rakib Hasan', 'rakib@example.com');
        $other = $this->makeUser('Nadia Islam', 'nadia@example.com');
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->get(route('admin.users.index', ['q' => 'rakib']))
            ->assertOk()->assertSee('Rakib Hasan')->assertDontSee('Nadia Islam');

        $this->actingAs($admin, 'admin')->get(route('admin.users.show', $other))
            ->assertOk()->assertSee('Nadia Islam')->assertSee('Standing');
    }

    public function test_banned_user_cannot_log_in(): void
    {
        $user = $this->makeUser('Banned Person', 'banned@example.com');
        $this->moderate($user, 'ban');

        $this->post('/login', ['login' => 'banned@example.com', 'password' => 'secret123A'])
            ->assertSessionHasErrors('login');
        $this->assertGuest('web');

        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'user.ban', 'target_id' => $user->id]);
    }

    public function test_a_signed_in_user_is_signed_out_once_banned(): void
    {
        $user = $this->makeUser('Still Here', 'here@example.com');
        $this->moderate($user, 'ban');

        $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_suspension_blocks_login_until_it_ends(): void
    {
        $user = $this->makeUser('Paused Person', 'paused@example.com');
        $this->moderate($user, 'suspend', 3);

        $this->post('/login', ['login' => 'paused@example.com', 'password' => 'secret123A'])
            ->assertSessionHasErrors('login');
        $this->assertGuest('web');

        $this->travel(4)->days();

        $this->post('/login', ['login' => 'paused@example.com', 'password' => 'secret123A'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_suspend_needs_a_number_of_days(): void
    {
        $user = $this->makeUser('No Days', 'nodays@example.com');

        $this->actingAs($this->admin(), 'admin')
            ->post(route('admin.users.moderate', $user), ['action' => 'suspend', 'reason' => 'Test reason'])
            ->assertSessionHasErrors('days');
        $this->assertNull($user->fresh()->moderation_status);
    }

    public function test_held_user_can_browse_but_cannot_post(): void
    {
        $brand = $this->makeUser('Held Brand', 'heldbrand@example.com', Mode::Brand);
        $this->moderate($brand, 'hold');

        $this->actingAs($brand->fresh())->get('/dashboard')->assertOk();

        $this->actingAs($brand->fresh())->from('/campaigns/create')->post('/campaigns', [
            'title' => 'New campaign', 'brief' => 'x', 'category' => 'food',
        ])->assertRedirect('/campaigns/create')->assertSessionHas('status');

        $this->assertSame(0, Campaign::query()->count());

        // Signing out still works.
        $this->actingAs($brand->fresh())->post('/logout')->assertRedirect(route('home'));
    }

    public function test_held_user_gets_no_payout_release(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com');
        $deal = $this->approvedDeal($brand, $creator);

        $this->moderate($creator, 'hold');
        $this->travel(8)->days();

        [$holds, $payouts] = app(EscrowService::class)->releaseDue();
        $released = PayoutRelease::releaseDue();

        $this->assertSame(0, $payouts);
        $this->assertSame(0, $holds);
        $this->assertCount(0, $released);
        $this->assertSame('queued', Payout::query()->where('deal_id', $deal->id)->value('status'));
        $this->assertSame('in_hold', $deal->fresh()->status);

        // Undo the hold: the next run releases as normal.
        $this->actingAs($this->admin(), 'admin')
            ->post(route('admin.users.lift', $creator), ['reason' => 'Checked and cleared'])
            ->assertRedirect();
        $this->backToWebGuard();

        [, $payouts] = app(EscrowService::class)->releaseDue();
        $this->assertSame(1, $payouts);
        $this->assertSame('ready', Payout::query()->where('deal_id', $deal->id)->value('status'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'user.lift', 'target_id' => $creator->id]);
    }

    public function test_held_creator_cannot_confirm_a_ready_payout(): void
    {
        $brand = $this->makeUser('Brand', 'brand@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com');
        $deal = $this->approvedDeal($brand, $creator);
        $this->travel(8)->days();
        app(EscrowService::class)->releaseDue();

        $this->moderate($creator, 'hold');

        $this->expectException(InvalidArgumentException::class);
        app(EscrowService::class)->confirmReceipt(Payout::query()->where('deal_id', $deal->id)->firstOrFail());
    }

    public function test_every_moderation_action_is_audited_with_reason(): void
    {
        $user = $this->makeUser('Audit Me', 'audit@example.com');
        $this->moderate($user, 'hold');
        $this->moderate($user, 'suspend', 2);
        $this->moderate($user, 'ban');

        $actions = AdminAuditLog::query()->where('target_id', $user->id)->where('target_type', User::class)->pluck('action')->all();
        $this->assertSame(['user.hold', 'user.suspend', 'user.ban'], $actions);
        $this->assertSame('Test reason', AdminAuditLog::query()->where('action', 'user.ban')->first()->changes['reason']);
    }
}
