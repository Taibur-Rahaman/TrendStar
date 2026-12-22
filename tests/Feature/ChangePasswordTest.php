<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        // fresh(): active_mode comes from the DB default, and strict
        // missing-attribute mode would throw on the created instance.
        return User::create(['name' => 'Asha', 'email' => 'asha@example.com', 'password' => 'secret123A'])->fresh();
    }

    private function insertSession(string $id, int $userId): void
    {
        // Laravel's DatabaseSessionHandler stores base64(serialize(data)).
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => base64_encode(serialize(['login_web_'.sha1(SessionGuard::class) => $userId, '_token' => 'x'])),
            'last_activity' => now()->timestamp,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('settings.password.edit'))->assertRedirect(route('login'));
        $this->put(route('settings.password.update'), [
            'current_password' => 'secret123A',
            'password' => 'newpass123B', 'password_confirmation' => 'newpass123B',
        ])->assertRedirect(route('login'));
    }

    public function test_signed_in_user_sees_the_form_and_settings_links_to_it(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->get(route('settings.index'))
            ->assertOk()->assertSee(route('settings.password.edit'));

        $this->actingAs($user)->get(route('settings.password.edit'))
            ->assertOk()
            ->assertSee('Current password')
            ->assertSee('New password')
            ->assertSee('Confirm new password');
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put(route('settings.password.update'), [
            'current_password' => 'not-the-password1',
            'password' => 'newpass123B', 'password_confirmation' => 'newpass123B',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Auth::attempt(['email' => 'asha@example.com', 'password' => 'secret123A']));
    }

    public function test_weak_or_mismatched_new_password_is_rejected(): void
    {
        $user = $this->makeUser();

        // Too short / no numbers / no letters: same rule as registration.
        foreach (['short1', 'onlyletters', '12345678'] as $weak) {
            $this->actingAs($user)->put(route('settings.password.update'), [
                'current_password' => 'secret123A',
                'password' => $weak, 'password_confirmation' => $weak,
            ])->assertSessionHasErrors('password');
        }

        $this->actingAs($user)->put(route('settings.password.update'), [
            'current_password' => 'secret123A',
            'password' => 'newpass123B', 'password_confirmation' => 'different123C',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Auth::attempt(['email' => 'asha@example.com', 'password' => 'secret123A']));
    }

    public function test_successful_change_rotates_remember_token_and_ends_other_sessions(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['remember_token' => 'old-remember-token'])->save();
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret123A']);
        $this->insertSession('other-device-session', $user->id);
        $this->insertSession('someone-elses-session', $other->id);

        // Pin the current session id via its cookie and seed it as a
        // stored session row: it must survive the change.
        $currentSessionId = str_repeat('a', 40);
        $this->insertSession($currentSessionId, $user->id);

        $this->actingAs($user)
            ->withCookie(config('session.cookie'), $currentSessionId)
            ->put(route('settings.password.update'), [
            'current_password' => 'secret123A',
            'password' => 'newpass123B', 'password_confirmation' => 'newpass123B',
        ])->assertRedirect(route('settings.index'))
            ->assertSessionHas('status', 'Your password was changed.');

        $fresh = $user->fresh();
        $this->assertNotSame('old-remember-token', $fresh->remember_token);
        $this->assertNotEmpty($fresh->remember_token);

        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-session']);
        $this->assertDatabaseHas('sessions', ['id' => $currentSessionId]);
        $this->assertDatabaseHas('sessions', ['id' => 'someone-elses-session']);
        $this->assertAuthenticated();

        // Old password no longer works; the new one does.
        Auth::logout();
        $this->assertFalse(Auth::attempt(['email' => 'asha@example.com', 'password' => 'secret123A']));
        $this->assertTrue(Auth::attempt(['email' => 'asha@example.com', 'password' => 'newpass123B']));
    }

    public function test_change_password_is_throttled_after_five_attempts_per_hour(): void
    {
        $user = $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->put(route('settings.password.update'), [
                'current_password' => 'wrong-password1',
                'password' => 'newpass123B', 'password_confirmation' => 'newpass123B',
            ])->assertSessionHasErrors('current_password');
        }

        // Sixth attempt within the hour is throttled, even with the
        // correct current password.
        $this->actingAs($user)->put(route('settings.password.update'), [
            'current_password' => 'secret123A',
            'password' => 'newpass123B', 'password_confirmation' => 'newpass123B',
        ])->assertStatus(429);
    }
}
