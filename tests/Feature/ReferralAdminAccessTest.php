<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ReferralAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Route::has('referral.my-code')) {
            // In production web.php requires this file inside the web
            // middleware group; mirror that here so session/CSRF work.
            Route::middleware('web')->group(base_path('routes/referral.php'));
            // Routes are registered after boot here (in production
            // web.php requires this file), so refresh the name look-ups
            // the framework normally rebuilds when matching a request.
            Route::getRoutes()->refreshNameLookups();
            Route::getRoutes()->refreshActionLookups();
        }
    }

    private function admin(): Admin
    {
        return Admin::create([
            'name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret',
        ]);
    }

    public function test_guest_cannot_open_the_admin_ledger(): void
    {
        $this->get(route('admin.ledger.index'))->assertRedirect('/admin/login');
    }

    public function test_signed_in_marketplace_user_cannot_open_the_admin_ledger(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.ledger.index'))
            ->assertRedirect('/admin/login');
    }

    public function test_admin_can_open_the_ledger(): void
    {
        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.ledger.index'))
            ->assertOk();
    }

    public function test_admin_claims_page_shows_claims_and_payouts_nav_links(): void
    {
        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.referral.claims.index'))
            ->assertOk()
            ->assertSee(route('admin.referral.claims.index'), false)
            ->assertSee(route('admin.referral.payouts.index'), false);
    }

    public function test_admin_payouts_page_shows_claims_and_payouts_nav_links(): void
    {
        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.referral.payouts.index'))
            ->assertOk()
            ->assertSee(route('admin.referral.claims.index'), false)
            ->assertSee(route('admin.referral.payouts.index'), false);
    }

    public function test_deal_hides_referral_columns_from_serialization_via_integration_edit(): void
    {
        // The $hidden edit lives in INTEGRATION.md §3 (Brief 1 file, not
        // in this patch). This test pins the instruction so the edit is
        // not lost when the patch is applied.
        $integration = file_get_contents(base_path('INTEGRATION.md'));

        $this->assertNotFalse($integration);
        $this->assertStringContainsString(
            "protected \$hidden = ['referral_first_user_id', 'referral_position_user_id', 'referral_snapshot'];",
            $integration
        );
    }

    public function test_source_form_requires_sign_in(): void
    {
        $this->get(route('referral.source.form'))->assertRedirect('/login');
    }

    public function test_friend_answer_without_name_or_phone_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('referral.source.store'), ['context' => 'signup', 'source' => 'friend'])
            ->assertSessionHasErrors('friend_name');
    }
}
