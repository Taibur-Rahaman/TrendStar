<x-app-shell title="Brand analytics" active="Dashboard">
<div class="wrap" style="padding-bottom:48px">
    <div class="h-sec" style="margin-top:20px"><h2>Brand analytics</h2><span class="pill or">Brand Pro</span></div>
    <div class="grid grid3" style="grid-template-columns:repeat(4,1fr)">
        <article class="glass camp">
            <div class="lbl">Total spend</div>
            <div class="v num">{{ \App\Support\Money::format((int) $analytics['spend_minor']) }}</div>
        </article>
        <article class="glass camp">
            <div class="lbl">Completed deals</div>
            <div class="v num">{{ number_format((int) $analytics['completed_deals']) }}</div>
        </article>
        <article class="glass camp">
            <div class="lbl">Avg views</div>
            <div class="v num">{{ number_format((int) $analytics['avg_views']) }}</div>
        </article>
        <article class="glass camp">
            <div class="lbl">Cost per 1,000 views</div>
            <div class="v num">{{ \App\Support\Money::format((int) $analytics['cost_per_thousand_views_minor']) }}</div>
        </article>
    </div>
    <p class="sm mute" style="margin-top:16px">Spend counts completed (paid out) deals only. Views are the average of the last 10 posts of the creators in those deals.</p>
</div>
</x-app-shell>
