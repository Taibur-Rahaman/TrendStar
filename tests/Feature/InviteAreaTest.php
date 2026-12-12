<?php

namespace Tests\Feature;

use App\Domain\Referral\ReferralLedgerService;
use App\Enums\Mode;
use App\Models\BrandProfile;
use App\Models\CreatorProfile;
use App\Models\Deal;
use App\Models\ReferralLedger;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/** Brief 8c: the "Invite & Earn" area, the neutral share link and the light view. */
class InviteAreaTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function ledger(): ReferralLedgerService
    {
        return app(ReferralLedgerService::class);
    }

    private function assertNoHiddenWords(string $html): void
    {
        $text = strtolower(strip_tags(preg_replace('#<script.*?</script>#s', '', $html)));
        $this->assertStringNotContainsString('referral', $text);
        $this->assertStringNotContainsString('commission', $text);
    }

    public function test_invite_area_in_both_modes_with_neutral_link_and_label(): void
    {
        $user = $this->makeUser('Rakib Hasan', 'rakib@example.com');

        foreach ([Mode::Creator, Mode::Brand] as $mode) {
            $user->forceFill(['active_mode' => $mode])->save();

            $dashboard = $this->actingAs($user->fresh())->get('/dashboard')->assertOk()->getContent();
            $this->assertStringContainsString('href="'.route('invite.index').'"', $dashboard);
            $this->assertStringContainsString('Invite &amp; Earn', $dashboard);

            $html = $this->actingAs($user->fresh())->get(route('invite.index'))->assertOk()
                ->assertSee('Invite & Earn')->assertSee('Balance to be paid')->assertSee('Brands you brought')
                ->assertSee('Joining bonus')->assertSee('Not active yet')->getContent();
            $this->assertNoHiddenWords($html);
        }

        $code = $user->fresh()->referralCodes()->value('code');
        $this->assertMatchesRegularExpression('/^TS-RAKIB-\d{4}$/', $code);
        $html = $this->actingAs($user->fresh())->get(route('invite.index'))->getContent();
        $this->assertStringContainsString(rtrim(config('app.url'), '/').'/'.$code, $html);
        $this->assertStringNotContainsString('/r/'.$code, $html);
    }

    public function test_no_route_path_mentions_refer(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin')) {
                continue;
            }
            $this->assertStringNotContainsString('refer', strtolower($route->uri()), $route->uri());
        }
    }

    public function test_share_link_visit_records_the_code_and_signup_keeps_it(): void
    {
        $inviter = $this->makeUser('Rakib Hasan', 'rakib@example.com');
        $code = $this->ledger()->issueCode($inviter)->code;

        $this->get('/'.$code)->assertRedirect(route('register'))->assertSessionHas('signup_referral_code', $code);
        $this->get('/'.strtolower($code))->assertRedirect(route('register'));
        $this->get('/TS-NOBODY-0000')->assertRedirect(route('home'));

        $this->post('/register', [
            'name' => 'New Brand', 'email' => 'newbrand@example.com', 'password' => 'secret123A',
            'password_confirmation' => 'secret123A', 'intent' => 'brand', 'source' => 'facebook',
        ])->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'newbrand@example.com')->sole();
        $this->assertSame($code, $user->signup_invite_code);

        // Later session, no code in the session: the brand still binds.
        $this->flushSession();
        $brand = new BrandProfile(['company_name' => 'New Brand Ltd']);
        $brand->user_id = $user->id;
        $brand->save();
        $this->assertSame($inviter->id, (int) $brand->fresh()->current_first_referrer_user_id);
    }

    public function test_light_view_until_a_profile_exists(): void
    {
        $inviter = $this->makeUser('Rakib Hasan', 'rakib@example.com');
        $code = $this->ledger()->issueCode($inviter)->code;
        $user = $this->makeUser('Joined Via Link', 'joined@example.com');
        $user->forceFill(['signup_invite_code' => $code])->save();

        $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('invite.index'));
        $html = $this->actingAs($user->fresh())->get(route('invite.index'))->assertOk()
            ->assertSee('You joined through an invite')->assertSee('Rakib Hasan')->getContent();
        $this->assertStringNotContainsString('href="'.route('wallet.index').'"', $html);
        $this->assertStringNotContainsString('href="'.route('messages.index').'" class="nav', $html);

        $profile = new CreatorProfile(['display_name' => 'Joined', 'category' => 'food']);
        $profile->user_id = $user->id;
        $profile->save();

        $this->actingAs($user->fresh())->get('/dashboard')->assertOk();
        $full = $this->actingAs($user->fresh())->get(route('invite.index'))->assertDontSee('You joined through an invite')->getContent();
        $this->assertStringContainsString('href="'.route('wallet.index').'"', $full);
    }

    public function test_balance_and_per_brand_earnings_come_from_the_ledger(): void
    {
        $me = $this->makeUser('Rakib Hasan', 'rakib@example.com');
        $owner = $this->makeUser('Owner', 'owner@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'creator@example.com');
        $brand = new BrandProfile(['company_name' => 'Acme Ltd']);
        $brand->user_id = $owner->id;
        $brand->save();
        $this->ledger()->bindFirstReferrer($brand->refresh(), $me);

        $deal = Deal::create(['reference' => 'TS-00001', 'brand_user_id' => $owner->id, 'creator_user_id' => $creator->id,
            'title' => 'Reel', 'amount_minor' => 1_000_000, 'currency' => 'BDT', 'status' => 'awaiting_escrow']);
        $this->ledger()->snapshotPartners($deal);
        $deal->forceFill(['status' => 'paid_out', 'paid_out_at' => now()])->save();
        $row = $this->ledger()->recordCompletedDeal($deal->refresh());
        $this->assertNotNull($row);
        $mine = (int) $row->first_minor;
        $this->assertGreaterThan(0, $mine);

        $html = $this->actingAs($me)->get(route('invite.index'))->assertOk()->assertSee('Acme Ltd')->getContent();
        $this->assertStringContainsString(Money::format($mine, 'BDT'), $html);

        // Display only: viewing the page writes nothing to the ledger.
        $this->assertSame(1, ReferralLedger::query()->count());
    }
}
