<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_page_loads_and_login_links_to_it(): void
    {
        $this->get('/forgot-password')->assertOk()->assertSee('Forgot your password?');

        $this->get('/login')->assertOk()
            ->assertSee('Forgot your password?')
            ->assertSee(route('password.request'));
    }

    public function test_reset_link_is_emailed_for_a_known_email(): void
    {
        Notification::fake();

        $user = User::create(['name' => 'Asha Rahman', 'email' => 'asha@example.com', 'password' => 'secret123A']);

        $this->post('/forgot-password', ['email' => 'asha@example.com'])
            ->assertRedirect()
            ->assertSessionHas('status', 'If an account exists for that email, we sent a password reset link.');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_unknown_email_gets_the_same_response_and_no_mail(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])
            ->assertRedirect()
            ->assertSessionHas('status', 'If an account exists for that email, we sent a password reset link.');

        Notification::assertNothingSent();
    }

    public function test_reset_with_a_valid_token_changes_the_password_and_user_can_log_in(): void
    {
        Notification::fake();

        $user = User::create(['name' => 'Asha Rahman', 'email' => 'asha@example.com', 'password' => 'secret123A']);
        $this->post('/forgot-password', ['email' => 'asha@example.com']);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        $this->assertNotEmpty($token);

        $this->get('/reset-password/'.$token.'?email=asha@example.com')->assertOk()->assertSee('Reset your password');

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'asha@example.com',
            'password' => 'newpass123B',
            'password_confirmation' => 'newpass123B',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Your password was reset. Log in with your new password.');

        $this->assertTrue(Hash::check('newpass123B', $user->fresh()->password));

        $this->post('/login', ['login' => 'asha@example.com', 'password' => 'newpass123B'])->assertRedirect('/dashboard');

        // The old password no longer works.
        auth()->logout();
        $this->post('/login', ['login' => 'asha@example.com', 'password' => 'secret123A'])->assertSessionHasErrors('login');
    }

    public function test_reset_token_is_single_use(): void
    {
        Notification::fake();

        $user = User::create(['name' => 'Asha Rahman', 'email' => 'asha@example.com', 'password' => 'secret123A']);
        $this->post('/forgot-password', ['email' => 'asha@example.com']);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'asha@example.com',
            'password' => 'newpass123B',
            'password_confirmation' => 'newpass123B',
        ])->assertRedirect(route('login'));

        // The same token a second time is rejected and the password stays.
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'asha@example.com',
            'password' => 'another123C',
            'password_confirmation' => 'another123C',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('newpass123B', $user->fresh()->password));
    }

    public function test_reset_with_an_invalid_token_is_rejected(): void
    {
        User::create(['name' => 'Asha Rahman', 'email' => 'asha@example.com', 'password' => 'secret123A']);

        $this->post('/reset-password', [
            'token' => 'not-a-real-token',
            'email' => 'asha@example.com',
            'password' => 'newpass123B',
            'password_confirmation' => 'newpass123B',
        ])->assertSessionHasErrors('email');

        $user = User::where('email', 'asha@example.com')->first();
        $this->assertTrue(Hash::check('secret123A', $user->password));
    }

    public function test_reset_with_mismatched_or_short_password_is_rejected(): void
    {
        Notification::fake();

        $user = User::create(['name' => 'Asha Rahman', 'email' => 'asha@example.com', 'password' => 'secret123A']);
        $this->post('/forgot-password', ['email' => 'asha@example.com']);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        // Mismatched confirmation.
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'asha@example.com',
            'password' => 'newpass123B',
            'password_confirmation' => 'different123B',
        ])->assertSessionHasErrors('password');

        // Too short (and no numbers rule is also covered by a letters-only try).
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'asha@example.com',
            'password' => 'abc123',
            'password_confirmation' => 'abc123',
        ])->assertSessionHasErrors('password');

        // Letters only, long enough, but no numbers.
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'asha@example.com',
            'password' => 'abcdefgh',
            'password_confirmation' => 'abcdefgh',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('secret123A', $user->fresh()->password));
    }

    public function test_forgot_password_requires_a_valid_email(): void
    {
        $this->post('/forgot-password', ['email' => ''])->assertSessionHasErrors('email');
        $this->post('/forgot-password', ['email' => 'not-an-email'])->assertSessionHasErrors('email');
    }
}
