<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Subscriptions\SubscriptionPlan;
use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        ]);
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

        if ($user->hasActiveSubscription($plan)) {
            return back()->withErrors(['plan' => "This account already has an active {$plan->label()}."]);
        }

        $admin = $request->user('admin');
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

        DB::transaction(function () use ($subscription, $payment, $data) {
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
        });

        AdminAudit::log($request->user('admin'), 'subscription.refund', Subscription::class, $subscription->id, [
            'payment_id' => $payment->id,
            'amount_minor' => (int) $payment->amount_minor,
            'reason' => $data['reason'],
        ], $request->ip());

        return back()->with('status', 'Refund recorded and subscription ended. Settle the money by hand: gateways are off.');
    }
}
