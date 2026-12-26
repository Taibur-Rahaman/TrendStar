<?php

namespace Tests\Feature;

use App\Domain\Deals\PayoutRelease;
use App\Domain\Payments\EscrowService;
use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Subscriptions\SubscriptionPlan;
use App\Domain\Subscriptions\SubscriptionService;
use App\Enums\Mode;
use App\Models\Admin;
use App\Models\PayoutMethod;
use App\Models\ReferralPayout;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * 2026-12-26 remaining-work lane: security headers, subscription
 * stub-billing gate, #39 unverified payout-method gate.
 */
class RemainingLaunchFixesTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    // ---- 1. Security headers + cookie flags ----

    public function test_web_responses_carry_security_headers(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // CSP is report-only (not enforced) and HSTS is not hardcoded.
        $csp = $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertNull($response->headers->get('Content-Security-Policy'));
        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }

    public function test_session_cookie_flags_are_secure_http_only_lax(): void
    {
        $this->assertTrue((bool) config('session.secure'));
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }

    // ---- 2. Subscription stub-billing gate ----

    public function test_subscribe_does_not_activate_when_self_serve_gate_is_off(): void
    {
        config(['trendstar.subscriptions.self_serve_enabled' => false]);
        $user = User::factory()->create();

        try {
            app(SubscriptionService::class)->subscribe($user, SubscriptionPlan::BrandPro);
            $this->fail('Subscribe should be blocked while billing is a stub.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('not open yet', $e->getMessage());
        }

        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, SubscriptionPayment::query()->count());
        $this->assertFalse($user->fresh()->hasActiveSubscription(SubscriptionPlan::BrandPro));
    }

    public function test_subscribe_http_post_is_blocked_with_clear_message_when_gate_off(): void
    {
        config(['trendstar.subscriptions.self_serve_enabled' => false]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('subscriptions.store'), ['plan' => 'brand_pro'])
            ->assertSessionHasErrors('plan');

        $this->assertSame(0, Subscription::query()->count());
        $this->actingAs($user)->get(route('subscriptions.index'))
            ->assertOk()
            ->assertSee('Online subscription payment is not open yet');
    }

    public function test_renew_does_not_extend_when_gate_off_and_existing_active_is_untouched(): void
    {
        $user = User::factory()->create();
        $subscription = Subscription::create([
            'user_id' => $user->id, 'plan' => SubscriptionPlan::BrandPro,
            'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addDays(10),
        ]);
        $endsAt = $subscription->ends_at;

        config(['trendstar.subscriptions.self_serve_enabled' => false]);
        try {
            app(SubscriptionService::class)->renew($subscription);
            $this->fail('Renew should be blocked while billing is a stub.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('not open yet', $e->getMessage());
        }

        $this->assertTrue($subscription->fresh()->isActive());
        $this->assertTrue($subscription->fresh()->ends_at->equalTo($endsAt));
        $this->assertSame(0, SubscriptionPayment::query()->count());
    }

    public function test_admin_manual_grant_still_works_when_gate_off(): void
    {
        config(['trendstar.subscriptions.self_serve_enabled' => false]);
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
        $user = $this->makeUser('Shop Owner', 'shop@example.com');

        $this->actingAs($admin, 'admin')->post(route('admin.subscriptions.grant'), [
            'user_id' => $user->id, 'plan' => 'brand_pro', 'months' => 1, 'reason' => 'Manual launch partner',
        ])->assertRedirect();

        $this->assertTrue($user->fresh()->hasActiveSubscription(SubscriptionPlan::BrandPro));
    }

    // ---- 3. #39 unverified payout-method gate ----

    private function methodFor(User $user, bool $verified, bool $default = true): PayoutMethod
    {
        return PayoutMethod::create([
            'user_id' => $user->id,
            'type' => 'bkash',
            'account_ref' => '01712345678',
            'account_ref_hash' => PayoutMethod::hashFor('bkash', '01712345678'),
            'is_default' => $default,
            'is_verified' => $verified,
            'verified_at' => $verified ? now() : null,
        ]);
    }

    public function test_unverified_default_method_blocks_escrow_and_deal_release(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);
        $this->methodFor($creator, verified: false);

        $this->travelTo(now()->addDays(8));
        [$holds, $payouts] = app(EscrowService::class)->releaseDue();
        $released = PayoutRelease::releaseDue();

        $this->assertSame(0, $holds);
        $this->assertSame(0, $payouts);
        $this->assertCount(0, $released);
        $this->assertSame('queued', $deal->payouts()->first()->fresh()->status);
        $this->assertSame('held', $deal->escrowHolds()->first()->fresh()->status);
        $this->assertSame('in_hold', $deal->fresh()->status);

        // Admin-visible reason.
        $reason = PayoutRelease::blockReason($deal->fresh());
        $this->assertNotNull($reason);
        $this->assertStringContainsString('not verified', $reason);
    }

    public function test_verified_method_passes_release(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);
        $this->methodFor($creator, verified: true);

        $this->travelTo(now()->addDays(8));
        [$holds, $payouts] = app(EscrowService::class)->releaseDue();

        $this->assertSame(1, $holds);
        $this->assertSame(1, $payouts);
        $this->assertSame('ready', $deal->payouts()->first()->fresh()->status);
        $this->assertNull(PayoutRelease::blockReason($deal->fresh()));
    }

    public function test_unverified_attached_method_blocks_confirm_receipt_and_release_deal(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);
        $method = $this->methodFor($creator, verified: false, default: false);
        $payout = $deal->payouts()->first();
        $payout->forceFill(['payout_method_id' => $method->id])->save();

        // Immediate (dispute/admin) release path.
        [, $readied] = app(EscrowService::class)->releaseDeal($deal->fresh());
        $this->assertSame(0, $readied);
        $this->assertSame('queued', $payout->fresh()->status);

        // Even if a payout somehow reached ready, final confirm is gated.
        $payout->forceFill(['status' => 'ready'])->save();
        try {
            app(EscrowService::class)->confirmReceipt($payout->fresh());
            $this->fail('Confirm receipt should be blocked for an unverified method.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('not verified', $e->getMessage());
        }
        $this->assertSame('ready', $payout->fresh()->status);
        $this->assertDatabaseMissing('wallet_ledger', ['user_id' => $creator->id, 'kind' => 'payout_received']);
    }

    public function test_unverified_method_blocks_referral_payout_mark_paid(): void
    {
        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
        $payee = $this->makeUser('Referrer', 'r@example.com');
        $this->methodFor($payee, verified: false);
        $payout = ReferralPayout::create([
            'user_id' => $payee->id, 'period_month' => '2026-12',
            'total_minor' => 50000, 'status' => ReferralPayout::STATUS_PENDING,
        ]);

        try {
            app(ReferralLedgerService::class)->markPayoutPaid($payout, 'bKash', 'REF-1', $admin);
            $this->fail('Referral payout should be blocked for an unverified method.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('not verified', $e->getMessage());
        }
        $this->assertSame(ReferralPayout::STATUS_PENDING, $payout->fresh()->status);
    }
}
