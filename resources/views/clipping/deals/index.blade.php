<x-app-shell title="Clipping deals" active="Clipping deals">
    <div class="hd"><div><div class="lbl">Pay per view</div><h1 style="margin-top:4px">Clipping deals</h1></div></div>
    <div class="glass panel">
        @forelse ($deals as $deal)
            <div class="irow" style="{{ $loop->first ? 'border-top:0' : '' }}">
                <div class="f1">
                    <div class="row gap8"><a class="b" href="{{ route('clipping.deals.show', $deal) }}">{{ $deal->campaign?->title ?? $deal->title }}</a><span class="pill gr">{{ ucfirst(str_replace('_', ' ', $deal->status)) }}</span></div>
                    <div class="xs mute">{{ $deal->reference }} · {{ $deal->brand->name }} → {{ $deal->creator->name }}</div>
                    <div class="xs mute">{{ number_format((int) $deal->clippingDeal?->views_counted) }} views counted · Earned {{ \App\Support\Money::format((int) $deal->clippingDeal?->earned_amount_minor, $deal->currency) }}</div>
                    @if ($deal->clippingDeal?->post_url)
                        <div class="xs"><a href="{{ $deal->clippingDeal->post_url }}" target="_blank" rel="noopener">View the published post ↗</a></div>
                    @endif
                </div>
                <span class="xs mute">{{ $deal->created_at->diffForHumans() }}</span>
                <a href="{{ route('clipping.deals.show', $deal) }}" aria-label="Open deal {{ $deal->reference }}"><x-icon name="chevron-right" :size="16" /></a>
            </div>
        @empty
            <div class="empty">No clipping deals yet. When a brand hires you for a clipping campaign — or you hire a creator — the deal shows up here with its views and earnings.</div>
        @endforelse
    </div>
</x-app-shell>
