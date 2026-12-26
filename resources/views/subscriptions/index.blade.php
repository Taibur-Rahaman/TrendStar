<x-app-shell title="Subscriptions" active="Subscriptions">
<div class="wrap" style="padding-bottom:48px">
    <div class="h-sec" style="margin-top:20px"><h2>Subscriptions</h2><span class="mute sm">Monthly plans with no extra fees</span></div>
    @unless ($selfServeEnabled ?? false)
        <div class="glass camp" style="margin-bottom:16px"><p class="sm" style="margin:0">Online subscription payment is not open yet, so plans cannot be started or renewed here right now. Existing subscriptions keep working until their end date. Please contact TrendStar support to arrange a plan manually.</p></div>
    @endunless

    <div class="grid grid3" style="grid-template-columns:repeat(3,1fr);align-items:start">
        @foreach ($plans as $plan)
            @continue($isBrand && $plan === \App\Domain\Subscriptions\SubscriptionPlan::CreatorBoost)
            @php $cfg = $plan->config(); @endphp
            <article class="glass camp">
                <div class="row sb">
                    <h3 style="margin:0">{{ $plan->label() }}</h3>
                    @if ($plan->isPriceUndecided())
                        <span class="pill gr">Price to be set</span>
                    @else
                        <span class="pill or">{{ \App\Support\Money::format($plan->priceMinor(), $plan->currency()) }}/mo</span>
                    @endif
                </div>
                <div class="dl" style="margin-top:12px">
                    @foreach ($plan->perks() as $perk)<span class="pill gr">{{ $perk }}</span>@endforeach
                </div>
                @if ($plan->isPriceUndecided())
                    <p class="sm mute" style="margin-top:12px">Price to be set / no charge was made. Subscribing now records a BDT 0 payment and gives you full access until the price is set.</p>
                @endif
                @if ($selfServeEnabled ?? false)
                <form method="post" action="{{ route('subscriptions.store') }}" style="margin-top:16px">
                    @csrf
                    <input type="hidden" name="plan" value="{{ $plan->value }}">
                    @if ($plan->value === 'sponsor_premium')
                        <label class="sm mute" for="niche">Your primary niche</label>
                        <select name="niche" id="niche" class="sm" style="display:block;width:100%;margin:6px 0 12px;padding:8px;border:1px solid var(--line);border-radius:8px;background:var(--card)">
                            @foreach ($categories as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    @endif
                    <button class="btn dk sm" type="submit" style="width:100%;justify-content:center">Subscribe</button>
                </form>
                @endif
            </article>
        @endforeach
    </div>

    <div class="h-sec" style="margin-top:32px"><h2>Your subscriptions</h2><span class="mute sm">{{ $subscriptions->count() }} active or past</span></div>
    @forelse ($subscriptions as $subscription)
        <article class="glass camp" style="margin-bottom:12px">
            <div class="row sb">
                <div>
                    <div class="b">{{ $subscription->plan->label() }}</div>
                    <div class="xs mute">
                        {{ ucfirst($subscription->status) }}
                        · ends {{ $subscription->ends_at->format('M j, Y') }}
                        @if ($subscription->cancel_at_period_end)· ends at period end @endif
                        @if (($subscription->meta['price_undecided'] ?? false)) · Price to be set / no charge was made @endif
                    </div>
                </div>
                <div class="row gap8">
                    @if ($subscription->status === 'active')
                        @if ($selfServeEnabled ?? false)
                        <form method="post" action="{{ route('subscriptions.renew', $subscription) }}">@csrf<button class="btn gh sm" type="submit">Renew</button></form>
                        @endif
                        @unless ($subscription->cancel_at_period_end)
                            <form method="post" action="{{ route('subscriptions.destroy', $subscription) }}">@csrf @method('DELETE')<button class="btn gh sm" type="submit">Cancel at period end</button></form>
                        @endunless
                    @endif
                </div>
            </div>
        </article>
    @empty
        <div class="empty">No subscriptions yet.</div>
    @endforelse
</div>
</x-app-shell>
