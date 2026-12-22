<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Subscriptions\SubscriptionPlan;
use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Services\Ops\SchedulerHeartbeat;
use App\Support\DeadlockRetry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Brief 8b: grant, cancel and refund a subscription, each audited.
 * No gateway is called: a grant has no payment, a refund is recorded
 * for the owner to settle by hand while gateways stay off.
 */
class SubscriptionAdminController extends Controller
{
    public function index(Request $request): View
    {
        $subscriptions = Subscription::query()
            ->with('user')
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.subscriptions.index', [
            'subscriptions' => $subscriptions,
            'plans' => SubscriptionPlan::cases(),
            'expiry' => $this->expiryVisibility(),
        ]);
    }

    /**
     * E4 (admin79 re-audit): read-only expiry visibility on the existing
     * subscriptions page. Display only — no expire/renew/extend action
     * is added here; expiry itself stays with the daily
     * trendstar:expire-subscriptions command (01:45 Asia/Dhaka) and
     * renewal with SubscriptionService. Windows are on ends_at, the
     * period end the expire command keys on; there is no separate
     * expired-at timestamp, so "recently expired" means status=expired
     * with ends_at inside the last 30 days. The heartbeat is the job's
     * scheduled_job_heartbeats row, or null when never recorded.
     *
     * @return array<string, mixed>
     */
    private function expiryVisibility(): array
    {
        $now = now();

        $byStatus = Subscription::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();
        foreach (['active', 'expired', 'cancelled', 'past_due'] as $status) {
            $byStatus[$status] ??= 0;
        }

        $byPlan = [];
        $activeByPlan = [];
        foreach (SubscriptionPlan::cases() as $plan) {
            $byPlan[$plan->value] = Subscription::query()->where('plan', $plan->value)->count();
            $activeByPlan[$plan->value] = Subscription::query()
                ->where('plan', $plan->value)->where('status', 'active')->count();
        }

        $expiringWithin = fn (int $days) => Subscription::query()
            ->where('status', 'active')
            ->where('ends_at', '>', $now)
            ->where('ends_at', '<=', $now->copy()->addDays($days));

        $cancelAtPeriodEnd = fn () => Subscription::query()
            ->where('status', 'active')
            ->where('cancel_at_period_end', true);

        $recentlyExpired = fn () => Subscription::query()
            ->where('status', 'expired')
            ->where('ends_at', '>=', $now->copy()->subDays(30))
            ->where('ends_at', '<=', $now);

        $heartbeats = SchedulerHeartbeat::all();

        return [
            'by_status' => $byStatus,
            'by_plan' => $byPlan,
            'active_by_plan' => $activeByPlan,
            'expiring_7d_count' => $expiringWithin(7)->count(),
            'expiring_30d_count' => $expiringWithin(30)->count(),
            'cancel_at_period_end_count' => $cancelAtPeriodEnd()->count(),
            'recently_expired_count' => $recentlyExpired()->count(),
            // Active rows already past ends_at are waiting on the next
            // daily expire run (or a missed one) — surface, never fix here.
            'overdue_active_count' => Subscription::query()
                ->where('status', 'active')
                ->where('ends_at', '<=', $now)
                ->count(),
            'expiring' => $expiringWithin(30)->with('user')->orderBy('ends_at')->limit(10)->get(),
            'cancel_at_period_end' => $cancelAtPeriodEnd()->with('user')->orderBy('ends_at')->limit(10)->get(),
            'recently_expired' => $recentlyExpired()->with('user')->orderByDesc('ends_at')->limit(10)->get(),
            'heartbeat' => $heartbeats['trendstar:expire-subscriptions'] ?? null,
        ];
    }

    public function grant(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'plan' => ['required', Rule::enum(SubscriptionPlan::class)],
            'months' => ['required', 'integer', 'min:1', 'max:24'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $user = User::findOrFail($data['user_id']);
        $plan = SubscriptionPlan::from($data['plan']);
        $admin = $request->user('admin');

        // Lock the user row (subscribe() locks the same row) and re-check
        // inside, so a grant racing a subscribe/grant cannot duplicate.
        $subscription = DeadlockRetry::transaction(function () use ($user, $plan, $data, $admin, $request) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $user->refresh();

            if ($user->hasActiveSubscription($plan)) {
                return null;
            }

            $subscription = Subscription::create([
                'user_id' => $user->id,
                'plan' => $plan,
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => now()->addMonths((int) $data['months']),
                'cancel_at_period_end' => true,
                'meta' => ['granted_by_admin_id' => $admin->id, 'reason' => $data['reason']],
            ]);

            AdminAudit::log($admin, 'subscription.grant', Subscription::class, $subscription->id, [
                'user_id' => $user->id, 'plan' => $plan->value, 'months' => (int) $data['months'], 'reason' => $data['reason'],
            ], $request->ip());

            return $subscription;
        });

        if ($subscription === null) {
            return back()->withErrors(['plan' => "This account already has an active {$plan->label()}."]);
        }

        return back()->with('status', "{$plan->label()} granted to {$user->name} for {$data['months']} month(s).");
    }

    public function cancel(Request $request, Subscription $subscription): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'when' => ['required', 'in:now,period_end'],
        ]);

        $before = ['status' => $subscription->status, 'ends_at' => $subscription->ends_at?->toDateTimeString()];

        if ($data['when'] === 'now') {
            $subscription->forceFill(['status' => 'cancelled', 'ends_at' => now(), 'cancel_at_period_end' => false])->save();
        } else {
            $subscription->forceFill(['cancel_at_period_end' => true])->save();
        }

        AdminAudit::log($request->user('admin'), 'subscription.cancel', Subscription::class, $subscription->id, [
            'before' => $before,
            'after' => ['status' => $subscription->status, 'ends_at' => $subscription->ends_at?->toDateTimeString()],
            'when' => $data['when'],
            'reason' => $data['reason'],
        ], $request->ip());

        return back()->with('status', $data['when'] === 'now' ? 'Subscription cancelled now.' : 'Subscription will end at the period end.');
    }

    public function refund(Request $request, Subscription $subscription): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        // Only a succeeded charge can be refunded: failed attempts
        // (status='failed') moved no money and must never be picked here.
        $payment = SubscriptionPayment::query()
            ->where('subscription_id', $subscription->id)
            ->where('gateway', '!=', 'manual_refund')
            ->where('status', 'succeeded')
            ->latest('id')->first();

        if ($payment === null || (int) $payment->amount_minor === 0) {
            return back()->withErrors(['reason' => 'There is no paid charge on this subscription to refund.']);
        }

        if (SubscriptionPayment::query()->where('subscription_id', $subscription->id)->where('gateway', 'manual_refund')
            ->where('reference', 'REFUND-'.$payment->id)->exists()) {
            return back()->withErrors(['reason' => 'That charge was already refunded.']);
        }

        // Lock the subscription and re-check the refund marker
        // inside: a simultaneous double-refund serialises instead of
        // both passing the check above and recording two manual
        // refunds for one charge (no unique backs the reference).
        $refunded = DeadlockRetry::transaction(function () use ($subscription, $payment, $data) {
            Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $subscription->refresh();

            if (SubscriptionPayment::query()->where('subscription_id', $subscription->id)->where('gateway', 'manual_refund')
                ->where('reference', 'REFUND-'.$payment->id)->exists()) {
                return false;
            }

            SubscriptionPayment::create([
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'amount_minor' => (int) $payment->amount_minor,
                'currency' => $payment->currency,
                'gateway' => 'manual_refund',
                'reference' => 'REFUND-'.$payment->id,
                'live' => false,
                'meta' => ['refund_of' => $payment->id, 'reason' => $data['reason']],
            ]);

            $subscription->forceFill(['status' => 'cancelled', 'ends_at' => now(), 'cancel_at_period_end' => false])->save();

            return true;
        });

        if (! $refunded) {
            return back()->withErrors(['reason' => 'That charge was already refunded.']);
        }

        AdminAudit::log($request->user('admin'), 'subscription.refund', Subscription::class, $subscription->id, [
            'payment_id' => $payment->id,
            'amount_minor' => (int) $payment->amount_minor,
            'reason' => $data['reason'],
        ], $request->ip());

        return back()->with('status', 'Refund recorded and subscription ended. Settle the money by hand: gateways are off.');
    }
}
