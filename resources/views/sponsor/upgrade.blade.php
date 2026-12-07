<x-app-shell title="Smart Match" active="Dashboard">
<div class="wrap" style="padding-bottom:48px">
    <div class="h-sec" style="margin-top:20px"><h2>Smart Match</h2></div>
    <article class="glass camp">
        <h3 style="margin-top:0">Sponsor Premium unlocks Smart Match</h3>
        <p class="sm mute">Join Sponsor Premium to get creators matched to your niche, grouped into your primary niche and adjacent niches, each with a Smart Match score. {{ \App\Support\Money::format(\App\Domain\Subscriptions\SubscriptionPlan::SponsorPremium->priceMinor()) }}/month.</p>
        <a class="btn dk sm" href="{{ route('subscriptions.index') }}">Join Sponsor Premium</a>
    </article>
</div>
</x-app-shell>
