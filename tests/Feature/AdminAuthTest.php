<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_area_redirects_guests_to_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_marketplace_user_cannot_enter_admin_area(): void
    {
        $user = User::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'secret123A']);

        $this->actingAs($user)->get('/admin')->assertRedirect('/admin/login');
        $this->post('/admin/login', ['email' => 'a@example.com', 'password' => 'secret123A'])->assertSessionHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_admin_signs_in_on_the_separate_guard(): void
    {
        Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret']);

        $this->post('/admin/login', ['email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret'])->assertRedirect('/admin');
        $this->assertAuthenticated('admin');
        $this->assertGuest('web');
        $this->get('/admin')->assertOk()->assertSee('Locked commission rules')->assertSee('30% of deal');
    }

    public function test_make_admin_command(): void
    {
        $this->artisan('trendstar:make-admin', ['email' => 'boss@trendstar.test', '--name' => 'Boss'])
            ->expectsQuestion('Password (min 12 characters)', 'correct-horse-battery')
            ->assertExitCode(0);

        $this->assertDatabaseHas('admins', ['email' => 'boss@trendstar.test']);
    }
}
