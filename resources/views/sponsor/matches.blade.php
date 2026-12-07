<x-app-shell title="Smart Match" active="Dashboard">
<div class="wrap" style="padding-bottom:48px">
    <div class="h-sec" style="margin-top:20px"><h2>Smart Match</h2><span class="pill or">Sponsor Premium</span></div>
    <p class="sm mute">Creators matched to your niche, scored locally on niche, audience and performance. Top creators are listed free; Premium creators hold a paid membership.</p>

    <div class="h-sec" style="margin-top:24px"><h2>Primary niche</h2><span class="mute sm">{{ count($primary) }} creators</span></div>
    @forelse ($primary as $suggestion)
        <article class="glass camp" style="margin-bottom:12px">
            <div class="row sb">
                <div>
                    <div class="b">{{ $suggestion->creator->display_name }} <span class="pill or">{{ $suggestion->badge }}</span></div>
                    <div class="xs mute">{{ $suggestion->creator->niche_label }} · {{ \App\Support\Money::compact((int) $suggestion->creator->effectiveAvgViews()) }} avg views · {{ number_format((float) $suggestion->creator->rating, 1) }} rating</div>
                </div>
                <div class="v num">Smart Match {{ $suggestion->score }}/100</div>
            </div>
        </article>
    @empty
        <div class="empty">No creators in your primary niche yet.</div>
    @endforelse

    <div class="h-sec" style="margin-top:32px"><h2>Adjacent niches</h2><span class="mute sm">{{ count($adjacent) }} creators</span></div>
    @forelse ($adjacent as $suggestion)
        <article class="glass camp" style="margin-bottom:12px">
            <div class="row sb">
                <div>
                    <div class="b">{{ $suggestion->creator->display_name }} <span class="pill or">{{ $suggestion->badge }}</span></div>
                    <div class="xs mute">{{ $suggestion->creator->niche_label }} · {{ \App\Support\Money::compact((int) $suggestion->creator->effectiveAvgViews()) }} avg views · {{ number_format((float) $suggestion->creator->rating, 1) }} rating</div>
                </div>
                <div class="v num">Smart Match {{ $suggestion->score }}/100</div>
            </div>
        </article>
    @empty
        <div class="empty">No creators in adjacent niches yet.</div>
    @endforelse
</div>
</x-app-shell>
