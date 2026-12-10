<x-app-shell title="Smart Match" active="Dashboard">
<div class="wrap" style="padding-bottom:48px">
    <div class="h-sec" style="margin-top:20px"><h2>Smart Match</h2></div>
    <article class="glass camp" style="max-width:560px;margin:0 auto">
        <h3 style="margin-top:0">Sponsor Premium unlocks Smart Match</h3>
        <p class="sm mute">Join Sponsor Premium to get creators matched to your niche, grouped into your primary niche and adjacent niches, each with a Smart Match score. {{ \App\Support\Money::format(\App\Domain\Subscriptions\SubscriptionPlan::SponsorPremium->priceMinor()) }}/month.</p>
        <div class="sm" style="margin-top:14px">
            <div class="b" style="margin-bottom:6px">What Smart Match does</div>
            <ul style="margin:0;padding-left:18px;line-height:1.7;color:var(--ink2)">
                <li>Creators matched to your niche</li>
                <li>Grouped into your primary niche and adjacent niches</li>
                <li>Each creator with a Smart Match score</li>
            </ul>
        </div>
        <a class="btn dk sm" href="{{ route('subscriptions.index') }}" style="margin-top:16px">Join Sponsor Premium</a>
    </article>
</div>
</x-app-shell>
