<?php

namespace App\Http\Controllers;

use App\Domain\Subscriptions\SubscriptionPaymentFailedException;
use App\Domain\Subscriptions\SubscriptionPlan;
use App\Domain\Subscriptions\SubscriptionService;
use App\Enums\Mode;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('subscriptions.index', [
            'plans' => SubscriptionPlan::cases(),
            // Creator Boost is a creator-only plan: the view hides it in
            // Brand mode, and SubscriptionService::subscribe() enforces it
            // server-side (G21, WS-5), so a direct POST in Brand mode is
            // rejected too. BrandPro and SponsorPremium render in both modes.
            'isBrand' => ($user->active_mode ?? Mode::Creator) === Mode::Brand,
            'subscriptions' => $user->subscriptions()->latest()->get(),
            // Stub-billing gate: hide self-serve subscribe/renew while
            // online payment is not open (service enforces it too).
            'selfServeEnabled' => (bool) config('trendstar.subscriptions.self_serve_enabled', false),
            'categories' => config('trendstar.categories'),
        ]);
    }

    public function store(Request $request, SubscriptionService $service): RedirectResponse
    {
        $data = $request->validate([
            'plan' => ['required', Rule::enum(SubscriptionPlan::class)],
            'niche' => ['nullable', 'string', 'max:40'],
        ]);

        $plan = SubscriptionPlan::from($data['plan']);

        try {
            $service->subscribe(
                $request->user(),
                $plan,
                array_filter(['niche' => $data['niche'] ?? null]),
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['plan' => $e->getMessage()]);
        } catch (SubscriptionPaymentFailedException) {
            // The failed attempt is recorded (status='failed'); no
            // subscription was created. Say so plainly, never success.
            return redirect()->route('subscriptions.index')
                ->with('error', "Payment for {$plan->label()} failed — no subscription was created and you were not charged. Please try again.");
        }

        return redirect()->route('subscriptions.index')
            ->with('status', "Subscribed to {$plan->label()}.");
    }

    public function renew(Request $request, Subscription $subscription, SubscriptionService $service): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);

        try {
            $service->renew($subscription);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['plan' => $e->getMessage()]);
        } catch (SubscriptionPaymentFailedException) {
            return redirect()->route('subscriptions.index')
                ->with('error', "Renewal payment for {$subscription->plan->label()} failed — your subscription was not extended. Please try again.");
        }

        return redirect()->route('subscriptions.index')
            ->with('status', "Your {$subscription->plan->label()} subscription was renewed.");
    }

    public function destroy(Request $request, Subscription $subscription, SubscriptionService $service): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);

        $service->cancel($subscription);

        return redirect()->route('subscriptions.index')
            ->with('status', "Your {$subscription->plan->label()} subscription will end on {$subscription->ends_at->format('M j, Y')}.");
    }
}
