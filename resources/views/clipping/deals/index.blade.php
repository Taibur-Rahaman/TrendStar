@php
    // Status pill: colour + human label per deal status (no raw snake_case).
    $dealPills = [
        'awaiting_escrow' => ['warn', 'Awaiting escrow'],
        'funded' => ['blue', 'Funded'],
        'posted' => ['ok', 'Posted'],
        'in_hold' => ['warn', 'In hold'],
        'paid_out' => ['gr', 'Paid out'],
    ];
    // The viewer is always a party to every deal listed (the controller
    // scopes to brand-or-creator), so the other party is decided by id,
    // not by the current mode.
    $viewerId = auth()->id();
@endphp
<x-app-shell title="Clipping deals" active="Clipping deals">
    <div class="hd"><div><div class="lbl">Pay per view</div><h1 style="margin-top:4px">Clipping deals</h1></div></div>
    <div class="glass panel">
        @forelse ($deals as $deal)
            @php $other = (int) $deal->brand_user_id === (int) $viewerId ? $deal->creator?->name : $deal->brand?->name; @endphp
            <div class="irow" style="{{ $loop->first ? 'border-top:0' : '' }}">
                <a class="stretch" href="{{ route('clipping.deals.show', $deal) }}" aria-label="Open deal {{ $deal->reference }}"></a>
                <div class="f1">
                    <div class="row gap8"><span class="b">{{ $deal->campaign?->title ?? $deal->title }}</span><span class="pill {{ ($dealPills[$deal->status][0] ?? 'gr') }}">{{ $dealPills[$deal->status][1] ?? ucfirst(str_replace('_', ' ', $deal->status)) }}</span></div>
                    <div class="xs mute">{{ $deal->reference }} · With {{ $other ?? 'Deleted account' }}</div>
                    @if ($deal->clippingDeal?->post_url)
                        <div class="xs" style="position:relative;z-index:1"><a href="{{ $deal->clippingDeal->post_url }}" target="_blank" rel="nofollow ugc noopener">View the published post <x-icon name="arrow-up-right" :size="14" /></a></div>
                    @endif
                </div>
                <div style="text-align:right;flex:none">
                    @if (! $deal->clippingDeal?->isPosted())
                        <div class="b num">—</div>
                        <div class="xs mute">Not started</div>
                    @else
                        <div class="b num">Earned {{ \App\Support\Money::format((int) $deal->clippingDeal->earned_amount_minor, $deal->currency) }}</div>
                        <div class="xs mute">{{ number_format((int) $deal->clippingDeal->views_counted) }} views counted</div>
                    @endif
                </div>
                <span class="xs mute">{{ $deal->created_at->diffForHumans() }}</span>
                <x-icon name="chevron-right" :size="16" />
            </div>
        @empty
            <div class="empty">
                @if (auth()->user()?->isInMode(\App\Enums\Mode::Brand))
                    <p style="margin:0 0 14px">No clipping deals yet. When you hire a creator for a clipping campaign, the deal shows up here with its views and earnings.</p>
                    <a class="btn or" href="{{ route('clipping.campaigns.create') }}"><x-icon name="plus" :size="16" />Post one</a>
                @else
                    <p style="margin:0 0 14px">No clipping deals yet. When a brand hires you for a clipping campaign, the deal shows up here with its views and earnings.</p>
                    <a class="btn or" href="{{ route('campaigns.index') }}"><x-icon name="compass" :size="16" />Browse clipping campaigns</a>
                @endif
            </div>
        @endforelse
    </div>
    <div style="margin-top:16px">{{ $deals->links() }}</div>
</x-app-shell>
