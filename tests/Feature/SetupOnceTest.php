<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Enums\Mode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * One-time setup endpoint (/once-setup-7f3a9c2e): token-protected page
 * that runs pending migrations and creates the first admin without SSH.
 * No token value is written anywhere in this file beyond the test-only
 * value set via config (never a real token).
 */
class SetupOnceTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-setup-token-9f2c7a';
    private const PATH = '/once-setup-7f3a9c2e';
    private const FAVOURITES_MIGRATION = '2026_12_09_000720_create_user_nav_favourites_table';

    protected function setUp(): void
    {
        parent::setUp();
        config(['setup.token' => self::TOKEN]);
    }

    public function test_returns_404_without_token(): void
    {
        $this->get(self::PATH)->assertNotFound();
        $this->post(self::PATH.'/migrate')->assertNotFound();
        $this->post(self::PATH.'/admin', [
            'email' => 'a@trendstar.test',
            'name' => 'A',
            'password' => 'a-long-test-secret',
            'password_confirmation' => 'a-long-test-secret',
        ])->assertNotFound();
        $this->assertDatabaseCount('admins', 0);
    }

    public function test_returns_404_with_wrong_token(): void
    {
        $this->get(self::PATH.'?token=wrong-token')->assertNotFound();
        $this->post(self::PATH.'/migrate', ['token' => 'wrong-token'])->assertNotFound();
    }

    public function test_returns_404_when_setup_token_empty(): void
    {
        config(['setup.token' => '']);

        $this->get(self::PATH.'?token='.self::TOKEN)->assertNotFound();
        $this->post(self::PATH.'/migrate', ['token' => self::TOKEN])->assertNotFound();
    }

    public function test_show_lists_pending_migrations(): void
    {
        $this->makeFavouritesMigrationPending();

        $this->get(self::PATH.'?token='.self::TOKEN)
            ->assertOk()
            ->assertSee('Pending migrations')
            ->assertSee(self::FAVOURITES_MIGRATION)
            ->assertSee('Create first admin');
    }

    public function test_migration_action_runs_pending_migrations_and_is_idempotent(): void
    {
        $this->makeFavouritesMigrationPending();

        $this->post(self::PATH.'/migrate', ['token' => self::TOKEN])
            ->assertRedirect(self::PATH.'?token='.self::TOKEN);

        $this->assertTrue(Schema::hasTable('user_nav_favourites'));
        $this->assertDatabaseHas('migrations', ['migration' => self::FAVOURITES_MIGRATION]);

        // Hitting it again must be safe: nothing left to run, table intact.
        $this->post(self::PATH.'/migrate', ['token' => self::TOKEN])
            ->assertRedirect(self::PATH.'?token='.self::TOKEN);
        $this->assertTrue(Schema::hasTable('user_nav_favourites'));
    }

    public function test_admin_creation_succeeds_when_table_empty(): void
    {
        $this->post(self::PATH.'/admin', [
            'token' => self::TOKEN,
            'email' => 'omixsolutions@gmail.com',
            'name' => 'Taibur Rahaman',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ])->assertRedirect(self::PATH.'?token='.self::TOKEN);

        $this->assertDatabaseHas('admins', ['email' => 'omixsolutions@gmail.com', 'is_super' => 1]);

        $admin = Admin::where('email', 'omixsolutions@gmail.com')->first();
        $this->assertSame('Taibur Rahaman', $admin->name);
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue(Hash::check('correct-horse-battery', $admin->password));
    }

    public function test_admin_creation_refused_when_admin_exists(): void
    {
        Admin::create(['name' => 'First', 'email' => 'first@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => true]);

        $this->post(self::PATH.'/admin', [
            'token' => self::TOKEN,
            'email' => 'second@trendstar.test',
            'name' => 'Second',
            'password' => 'another-long-secret',
            'password_confirmation' => 'another-long-secret',
        ])->assertRedirect(self::PATH.'?token='.self::TOKEN)
            ->assertSessionHasErrors('admin');

        $this->assertDatabaseCount('admins', 1);
        $this->assertDatabaseMissing('admins', ['email' => 'second@trendstar.test']);
    }

    public function test_admin_form_hidden_when_admin_exists(): void
    {
        Admin::create(['name' => 'First', 'email' => 'first@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => true]);

        $this->get(self::PATH.'?token='.self::TOKEN)
            ->assertOk()
            ->assertSee('An admin account already exists')
            ->assertDontSee('Create first admin</button>')
            ->assertDontSee('password_confirmation');
    }

    public function test_dashboard_recovers_after_setup_migrate_when_favourites_table_missing(): void
    {
        $user = User::create(['name' => 'Creator', 'email' => 'creator@trendstar.test', 'password' => 'secret123A', 'active_mode' => Mode::Creator]);

        $this->makeFavouritesMigrationPending();

        // Live fault reproduced: the app shell queries the missing table.
        $this->actingAs($user)->get('/dashboard')->assertStatus(500);

        // The setup endpoint runs the pending migration.
        $this->post(self::PATH.'/migrate', ['token' => self::TOKEN])
            ->assertRedirect(self::PATH.'?token='.self::TOKEN);
        $this->assertTrue(Schema::hasTable('user_nav_favourites'));

        // Dashboard renders again.
        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_password_under_12_chars_rejected(): void
    {
        $this->post(self::PATH.'/admin', [
            'token' => self::TOKEN,
            'email' => 'short@trendstar.test',
            'name' => 'Short',
            'password' => 'only-11-ch',
            'password_confirmation' => 'only-11-ch',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseCount('admins', 0);
    }

    public function test_password_confirmation_must_match(): void
    {
        $this->post(self::PATH.'/admin', [
            'token' => self::TOKEN,
            'email' => 'mismatch@trendstar.test',
            'name' => 'Mismatch',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'different-horse-battery',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseCount('admins', 0);
    }

    /** Simulate live: favourites table + its migration row removed. */
    private function makeFavouritesMigrationPending(): void
    {
        Schema::dropIfExists('user_nav_favourites');
        DB::table('migrations')->where('migration', self::FAVOURITES_MIGRATION)->delete();

        $this->assertFalse(Schema::hasTable('user_nav_favourites'));
    }
}
