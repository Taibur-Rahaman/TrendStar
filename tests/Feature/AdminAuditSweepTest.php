<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Notifications\OpsHealthAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin audit-coverage sweep: every admin write action was inspected
 * for AdminAudit logging. All were already audited except marking the
 * dashboard system notices read, which now writes an
 * `admin.notifications_read` row (only when notices were actually
 * cleared). Behaviour is otherwise unchanged.
 */
class AdminAuditSweepTest extends TestCase
{
    use RefreshDatabase;
    use CreatesLaneDFixtures;

    private function notice(Admin $admin): void
    {
        $admin->notify(new OpsHealthAlert([
            'healthy' => false,
            'problems' => ['Scheduled job payouts:release-due has never run successfully (no heartbeat).'],
            'failed_jobs' => 0,
            'log_errors_24h' => 0,
        ]));
    }

    public function test_marking_notices_read_writes_one_audit_row_with_the_count(): void
    {
        $admin = $this->makeAdmin();
        $other = $this->makeAdmin(['email' => 'other-admin@trendstar.test']);
        $this->notice($admin);
        $this->notice($admin);
        $this->notice($other);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.notifications.read'))
            ->assertRedirect(route('admin.dashboard'));

        $this->assertSame(0, $admin->fresh()->unreadNotifications()->count());
        $this->assertSame(1, $other->fresh()->unreadNotifications()->count());

        $rows = AdminAuditLog::where('action', 'admin.notifications_read')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($admin->id, $rows[0]->admin_id);
        $this->assertSame(Admin::class, $rows[0]->target_type);
        $this->assertSame($admin->id, $rows[0]->target_id);
        $this->assertSame(['count' => 2], $rows[0]->changes);
        $this->assertNotNull($rows[0]->ip_address);
    }

    public function test_marking_read_with_nothing_unread_writes_no_audit_row(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.notifications.read'))
            ->assertRedirect(route('admin.dashboard'));

        $this->assertSame(0, AdminAuditLog::where('action', 'admin.notifications_read')->count());
    }

    public function test_guest_and_marketplace_user_cannot_mark_admin_notices_read(): void
    {
        $admin = $this->makeAdmin();
        $this->notice($admin);

        $this->post(route('admin.notifications.read'))
            ->assertRedirect(route('admin.login'));

        $user = User::create([
            'name' => 'Marketplace User',
            'email' => 'marketplace@trendstar.test',
            'password' => 'a-long-user-secret',
        ]);
        $this->actingAs($user)
            ->post(route('admin.notifications.read'))
            ->assertRedirect(route('admin.login'));

        $this->assertSame(1, $admin->fresh()->unreadNotifications()->count());
        $this->assertSame(0, AdminAuditLog::where('action', 'admin.notifications_read')->count());
    }
}
