<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_with_phone_only_sets_the_chosen_mode(): void
    {
        $this->post('/register', [
            'name' => 'Farhan Hossain',
            'phone' => '01712-345678',
            'password' => 'secret123A',
            'password_confirmation' => 'secret123A',
            'intent' => 'brand',
            'source' => 'google',
        ])->assertRedirect('/dashboard');

        $user = User::firstOrFail();
        $this->assertSame('+8801712345678', $user->phone);
        $this->assertNull($user->email);
        $this->assertSame(Mode::Brand, $user->active_mode);
        $this->assertAuthenticatedAs($user);
    }

    public function test_register_needs_email_or_phone(): void
    {
        $this->post('/register', [
            'name' => 'No Contact',
            'password' => 'secret123A',
            'password_confirmation' => 'secret123A',
            'intent' => 'creator',
        ])->assertSessionHasErrors(['email', 'phone']);

        $this->assertGuest();
    }

    public function test_login_with_email_or_phone(): void
    {
        $user = User::create(['name' => 'Nusrat Jahan', 'email' => 'nusrat@example.com', 'phone' => '+8801812345678', 'password' => 'secret123A']);

        $this->post('/login', ['login' => 'NUSRAT@example.com', 'password' => 'secret123A'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        $this->post('/login', ['login' => '01812-345678', 'password' => 'secret123A'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_rejected_and_rate_limited(): void
    {
        User::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'secret123A']);

        foreach (range(1, 5) as $i) {
            $this->post('/login', ['login' => 'a@example.com', 'password' => 'wrong'])->assertSessionHasErrors('login');
        }
        $this->post('/login', ['login' => 'a@example.com', 'password' => 'secret123A'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_mode_switch_changes_the_active_mode(): void
    {
        $user = User::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'secret123A', 'active_mode' => 'creator']);

        $this->actingAs($user)->post('/mode', ['mode' => 'brand'])->assertRedirect('/dashboard');
        $this->assertSame(Mode::Brand, $user->fresh()->active_mode);

        $this->actingAs($user)->get('/dashboard')->assertSee('Brand mode')->assertSee('Post campaign');

        $this->actingAs($user)->post('/mode', ['mode' => 'admin'])->assertSessionHasErrors('mode');
    }
}
