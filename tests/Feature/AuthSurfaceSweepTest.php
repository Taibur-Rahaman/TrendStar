<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthSurfaceSweepTest extends TestCase
{
    use RefreshDatabase;

    private function insertSession(string $id, string $guard, int $userId): void
    {
        // Laravel's DatabaseSessionHandler stores base64(serialize(data)).
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => base64_encode(serialize(['login_'.$guard.'_'.sha1(SessionGuard::class) => $userId, '_token' => 'x'])),
            'last_activity' => now()->timestamp,
        ]);
    }

    public function test_guest_auth_throttles_have_isolated_buckets(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertRedirect();
        }
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertStatus(429);

        // Exhausting forgot-password must not consume the register or
        // reset-password buckets (validation errors, not 429).
        $this->post('/register', [])->assertSessionHasErrors();
        $this->post('/reset-password', [])->assertSessionHasErrors();
    }

    public function test_failed_admin_login_for_known_admin_is_audited(): void
    {
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);

        $this->post('/admin/login', ['email' => 'OPS@trendstar.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => 'These details do not match an admin account.']);
        $this->assertGuest('admin');

        $row = AdminAuditLog::where('action', 'admin.login_failed')->sole();
        $this->assertSame($admin->id, $row->admin_id);
        $this->assertSame(Admin::class, $row->target_type);
        $this->assertSame($admin->id, (int) $row->target_id);
        $this->assertNull($row->changes);
        $this->assertNotNull($row->ip_address);
    }

    public function test_failed_admin_login_for_unknown_email_is_not_audited_and_looks_the_same(): void
    {
        $this->post('/admin/login', ['email' => 'ghost@trendstar.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => 'These details do not match an admin account.']);
        $this->assertGuest('admin');
        $this->assertSame(0, AdminAuditLog::count());
    }

    public function test_failed_login_for_disabled_admin_is_audited(): void
    {
        $admin = Admin::create(['name' => 'Gone', 'email' => 'gone@trendstar.test', 'password' => 'a-long-admin-secret']);
        $admin->delete();

        $this->post('/admin/login', ['email' => 'gone@trendstar.test', 'password' => 'a-long-admin-secret'])
            ->assertSessionHasErrors(['email' => 'These details do not match an admin account.']);
        $this->assertSame(1, AdminAuditLog::where('action', 'admin.login_failed')->where('admin_id', $admin->id)->count());
    }

    public function test_admin_login_still_fails_cleanly_if_audit_table_is_unavailable(): void
    {
        Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);
        Schema::drop('admin_audit_logs');

        $this->post('/admin/login', ['email' => 'ops@trendstar.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => 'These details do not match an admin account.']);
        $this->assertGuest('admin');
    }

    public function test_phone_format_variants_share_one_login_attempt_bucket(): void
    {
        User::create(['name' => 'Phone User', 'phone' => '+8801712345678', 'password' => 'secret123A']);

        foreach (['01712345678', '+8801712345678', '8801712345678', '01712-345678', '+880 1712 345678'] as $variant) {
            $this->post('/login', ['login' => $variant, 'password' => 'wrong-password'])
                ->assertSessionHasErrors(['login' => 'These details do not match an account.']);
        }

        // Sixth attempt, yet another format, even with the right password.
        $this->post('/login', ['login' => '01712 345 678', 'password' => 'secret123A'])
            ->assertSessionHasErrors('login');
        $this->assertGuest('web');
    }

    public function test_successful_login_clears_failed_attempts(): void
    {
        User::create(['name' => 'Asha', 'email' => 'asha@example.com', 'password' => 'secret123A']);

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['login' => 'ASHA@example.com', 'password' => 'wrong-password'])
                ->assertSessionHasErrors('login');
        }
        $this->post('/login', ['login' => 'asha@example.com', 'password' => 'secret123A'])->assertRedirect('/dashboard');
        $this->post('/logout');

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['login' => 'asha@example.com', 'password' => 'wrong-password'])
                ->assertSessionHasErrors(['login' => 'These details do not match an account.']);
        }
    }

    public function test_banned_login_with_remember_does_not_stay_signed_in_and_cycles_remember_token(): void
    {
        $user = User::create(['name' => 'Banned', 'email' => 'banned@example.com', 'password' => 'secret123A']);
        $user->forceFill(['moderation_status' => 'banned', 'remember_token' => 'original-remember-token'])->save();

        $this->post('/login', ['login' => 'banned@example.com', 'password' => 'secret123A', 'remember' => '1'])
            ->assertSessionHasErrors('login');
        $this->assertGuest('web');
        $this->assertNotSame('original-remember-token', $user->fresh()->remember_token);
    }

    public function test_marketplace_password_reset_invalidates_other_web_sessions(): void
    {
        Notification::fake();
        $user = User::create(['name' => 'Asha', 'email' => 'asha@example.com', 'password' => 'secret123A']);
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret123A']);
        $this->insertSession('target-web-session', 'web', $user->id);
        $this->insertSession('other-web-session', 'web', $other->id);

        $this->post('/forgot-password', ['email' => 'asha@example.com']);
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->post('/reset-password', [
            'token' => $token, 'email' => 'asha@example.com',
            'password' => 'newpass123B', 'password_confirmation' => 'newpass123B',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseMissing('sessions', ['id' => 'target-web-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'other-web-session']);
    }

    public function test_admin_password_reset_invalidates_base64_encoded_sessions(): void
    {
        $super = Admin::create(['name' => 'Owner', 'email' => 'owner@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => true]);
        $ops = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);
        $this->insertSession('target-admin-session', 'admin', $ops->id);
        $this->insertSession('other-admin-session', 'admin', $super->id);

        $this->actingAs($super, 'admin')->post(route('admin.admins.password', $ops->id), [
            'password' => 'brand-new-secret-1', 'password_confirmation' => 'brand-new-secret-1',
        ])->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['id' => 'target-admin-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'other-admin-session']);
    }

    public function test_admin_own_password_change_ends_other_sessions_and_remember_token(): void
    {
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);
        $admin->forceFill(['remember_token' => 'old-remember-token'])->save();
        $this->insertSession('other-admin-session', 'admin', $admin->id);

        $this->actingAs($admin, 'admin')->post(route('admin.account.password'), [
            'current_password' => 'a-long-admin-secret',
            'password' => 'brand-new-secret-1', 'password_confirmation' => 'brand-new-secret-1',
        ])->assertRedirect()->assertSessionHas('status', 'Your password was changed.');

        $this->assertDatabaseMissing('sessions', ['id' => 'other-admin-session']);
        $this->assertNull($admin->fresh()->remember_token);
        $this->assertAuthenticated('admin');
    }

    public function test_forgot_and_reset_accept_email_case_variants(): void
    {
        Notification::fake();
        $user = User::create(['name' => 'Asha', 'email' => 'asha@example.com', 'password' => 'secret123A']);

        $this->post('/forgot-password', ['email' => 'ASHA@Example.com'])
            ->assertSessionHas('status', 'If an account exists for that email, we sent a password reset link.');
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $this->assertNotEmpty($token);

        $this->post('/reset-password', [
            'token' => $token, 'email' => 'Asha@EXAMPLE.com',
            'password' => 'newpass123B', 'password_confirmation' => 'newpass123B',
        ])->assertRedirect(route('login'));
    }

    public function test_admin_create_rejects_case_variant_of_existing_email(): void
    {
        $super = Admin::create(['name' => 'Owner', 'email' => 'owner@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => true]);
        Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);

        $this->actingAs($super, 'admin')->post(route('admin.admins.store'), [
            'name' => 'Clone', 'email' => 'OPS@trendstar.test', 'password' => 'a-long-admin-secret',
        ])->assertSessionHasErrors('email');
        $this->assertSame(2, Admin::count());
    }

    public function test_marketplace_logout_preserves_concurrent_admin_session(): void
    {
        $user = User::create(['name' => 'Asha', 'email' => 'asha@example.com', 'password' => 'secret123A']);
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);

        $this->actingAs($user->fresh())->actingAs($admin->fresh(), 'admin')
            ->withSession(['login_admin_'.sha1(SessionGuard::class) => $admin->id])
            ->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest('web');
        $this->assertAuthenticated('admin');
        // The admin login must survive in the shared session itself,
        // not just in the guard's in-memory user.
        $this->assertSame($admin->id, (int) session('login_admin_'.sha1(SessionGuard::class)));
    }

    public function test_admin_logout_preserves_concurrent_marketplace_session(): void
    {
        $user = User::create(['name' => 'Asha', 'email' => 'asha@example.com', 'password' => 'secret123A']);
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);

        $this->actingAs($user->fresh())->actingAs($admin->fresh(), 'admin')
            ->withSession(['login_web_'.sha1(SessionGuard::class) => $user->id]);
        $sessionId = session()->getId();
        $this->post('/admin/logout')->assertRedirect(route('admin.login'));
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertGuest('admin');
        $this->assertAuthenticated('web');
        $this->assertSame($user->id, (int) session('login_web_'.sha1(SessionGuard::class)));
    }
}
