<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Guest-auth throttle bucket isolation.
 *
 * Register / forgot-password / reset-password each allow 10 requests per
 * minute per IP, but in separate buckets (key prefixes guest-register,
 * guest-forgot-password, guest-reset-password): exhausting one must never
 * 429 another from the same IP, and each must still 429 at its own limit.
 * The controller RateLimiters (marketplace login 5/min, admin login
 * 5/5min, keyed login:/admin-login: + identity + IP) must likewise be
 * isolated from the route throttles and from each other.
 */
class GuestThrottleIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** POST $uri $times with a payload that never succeeds, asserting no 429. */
    private function exhaust(string $uri, array $payload, int $times = 10): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->post($uri, $payload)->assertStatus(302);
        }
        // The next request in the same minute hits this route's own limit.
        $this->post($uri, $payload)->assertStatus(429);
    }

    public function test_register_then_forgot_then_reset_each_limit_independently(): void
    {
        // Exhaust register (validation errors still consume the bucket).
        $this->exhaust('/register', []);

        // Forgot-password is unaffected: a full 10 of its own, then 429.
        $this->exhaust('/forgot-password', ['email' => 'nobody@example.com']);

        // Reset-password is unaffected by both: a full 10, then 429.
        $this->exhaust('/reset-password', []);
    }

    public function test_reset_then_forgot_then_register_each_limit_independently(): void
    {
        // Reverse order, covering the remaining ordered pairs.
        $this->exhaust('/reset-password', []);
        $this->exhaust('/forgot-password', ['email' => 'nobody@example.com']);
        $this->exhaust('/register', []);
    }

    public function test_exhausted_guest_throttles_do_not_block_login(): void
    {
        User::create(['name' => 'Asha', 'email' => 'asha@example.com', 'password' => 'secret123A']);

        $this->exhaust('/register', []);
        $this->exhaust('/forgot-password', ['email' => 'nobody@example.com']);
        $this->exhaust('/reset-password', []);

        // Correct credentials still sign in from the same IP.
        $this->post('/login', ['login' => 'asha@example.com', 'password' => 'secret123A'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticated('web');
    }

    public function test_login_limiter_is_isolated_from_guest_throttles_and_admin_login(): void
    {
        $this->exhaust('/forgot-password', ['email' => 'nobody@example.com']);

        // Marketplace login still gets its own 5 failed attempts...
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => 'asha@example.com', 'password' => 'wrong-password'])
                ->assertSessionHasErrors(['login' => 'These details do not match an account.']);
        }
        // ...and then its own limiter blocks the sixth.
        $this->post('/login', ['login' => 'asha@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('login');

        // Admin login for the same identity/IP is a separate bucket:
        // credential error, not the too-many-attempts error.
        $this->post('/admin/login', ['email' => 'asha@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => 'These details do not match an admin account.']);
    }

    public function test_admin_login_limiter_is_isolated_from_marketplace_login(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['email' => 'ops@example.com', 'password' => 'wrong-password'])
                ->assertSessionHasErrors(['email' => 'These details do not match an admin account.']);
        }
        $this->post('/admin/login', ['email' => 'ops@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => 'Too many attempts. Try again later.']);

        // Marketplace login for the same identity/IP still attempts.
        $this->post('/login', ['login' => 'ops@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['login' => 'These details do not match an account.']);
    }

    public function test_every_throttled_route_has_its_own_bucket_prefix(): void
    {
        $prefixes = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && (str_contains($middleware, 'ThrottleRequests:') || str_starts_with($middleware, 'throttle:'))) {
                    $params = explode(',', substr($middleware, strpos($middleware, ':') + 1));
                    $this->assertCount(3, $params, "Unprefixed throttle on {$route->uri()}: {$middleware}");
                    $prefixes[] = $params[2];
                }
            }
        }

        $this->assertNotEmpty($prefixes);
        $this->assertSame($prefixes, array_values(array_unique($prefixes)), 'Throttle bucket prefixes must be unique.');
        $this->assertContains('guest-register', $prefixes);
        $this->assertContains('guest-forgot-password', $prefixes);
        $this->assertContains('guest-reset-password', $prefixes);
        $this->assertContains('livewire-upload', $prefixes);
    }
}
