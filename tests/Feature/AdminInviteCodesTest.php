<?php

namespace Tests\Feature;

use App\Domain\Referral\ReferralLedgerService;
use App\Enums\Mode;
use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\ReferralCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * E6 (admin79 re-audit): read-only admin invite-code oversight over the
 * existing storage (referral_codes, users.signup_invite_code,
 * referral_code_uses). Seeded through the real services/storage, never
 * by mocking the page. Admin guard only; nothing here may surface in
 * brand/creator UI.
 */
class AdminInviteCodesTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
    }

    public function test_admin_sees_codes_signups_and_bindings_accurately(): void
    {
        $ledger = app(ReferralLedgerService::class);
        $inviter = $this->makeUser('Rakib Hasan', 'rakib@example.com');
        $code = $ledger->issueCode($inviter);

        // Two signups arrived through the code; one names a code that
        // was never issued (abuse/typo signal).
        foreach (['joined1@example.com', 'joined2@example.com'] as $email) {
            $this->makeUser('Joined', $email)->forceFill(['signup_invite_code' => $code->code])->save();
        }
        $this->makeUser('Odd', 'odd@example.com')->forceFill(['signup_invite_code' => 'TS-GHOST-0000'])->save();

        // One brand bound to the code as first referrer.
        $owner = $this->makeUser('Owner', 'owner@example.com', Mode::Brand);
        $brand = new BrandProfile(['company_name' => 'Acme Ltd']);
        $brand->user_id = $owner->id;
        $brand->save();
        $this->assertTrue($ledger->bindFirstReferrer($brand->refresh(), $inviter));

        // A second, revoked code.
        $other = $this->makeUser('Sadia Rahman', 'sadia@example.com');
        ReferralCode::create(['user_id' => $other->id, 'code' => 'TS-SADIA-1234', 'status' => ReferralCode::STATUS_REVOKED, 'is_active' => false]);

        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.invite-codes.index'));

        $response->assertOk()
            ->assertSee('Invite codes')
            ->assertSee($code->code)
            ->assertSee('Rakib Hasan')
            ->assertSee('rakib@example.com')
            ->assertSee('TS-SADIA-1234')
            ->assertSee('Revoked')
            ->assertSee('Acme Ltd')
            ->assertSee('First')
            ->assertSee('name a code that is not issued');

        $this->assertSame(
            ['codes' => 2, 'active' => 1, 'revoked' => 1, 'signups' => 3, 'bindings' => 1],
            $response->viewData('counts')
        );
        $this->assertSame(1, $response->viewData('unknownSignupCodes'));

        $row = collect($response->viewData('codes')->items())->firstWhere('code', $code->code);
        $this->assertSame(2, (int) $row->signups_count);
        $this->assertSame(1, (int) $row->uses_count);

        // Identity hashes are never rendered.
        $hash = $brand->referralCodeUses()->value('identity_hash');
        $this->assertNotEmpty($hash);
        $response->assertDontSee($hash);
    }

    public function test_empty_state_is_honest(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.invite-codes.index'));

        $response->assertOk()
            ->assertSee('0 codes issued')
            ->assertSee('No invite codes have been issued yet.')
            ->assertSee('No brand bindings recorded yet.')
            ->assertDontSee('name a code that is not issued');
        $this->assertSame(
            ['codes' => 0, 'active' => 0, 'revoked' => 0, 'signups' => 0, 'bindings' => 0],
            $response->viewData('counts')
        );
    }

    public function test_search_filters_by_code_and_owner(): void
    {
        $ledger = app(ReferralLedgerService::class);
        $rakibCode = $ledger->issueCode($this->makeUser('Rakib Hasan', 'rakib@example.com'))->code;
        $sadiaCode = $ledger->issueCode($this->makeUser('Sadia Rahman', 'sadia@example.com'))->code;

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.invite-codes.index', ['q' => 'sadia']))
            ->assertOk()->assertSee($sadiaCode)->assertDontSee($rakibCode);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.invite-codes.index', ['q' => 'TS-NOBODY-9999']))
            ->assertOk()->assertSee('No invite codes match.');
    }

    public function test_page_is_read_only(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.invite-codes.index'))
            ->assertStatus(405);
    }

    public function test_guest_and_non_admin_cannot_see_the_page(): void
    {
        $this->get(route('admin.invite-codes.index'))
            ->assertRedirect(route('admin.login'));

        $user = User::factory()->create();
        $this->actingAs($user)
            ->get(route('admin.invite-codes.index'))
            ->assertRedirect(route('admin.login'));
    }
}
