<x-app-shell title="Wallet" active="Wallet">
    <div class="hd"><div><div class="lbl">Money</div><h1 style="margin-top:4px">Wallet</h1></div></div>
    <div class="k4">
        <div class="glass kpi"><span class="lbl">In {{ config('trendstar.payout_hold_days') }}-day hold</span><div class="v num" data-bal-amt>{{ \App\Support\Money::format($totals['in_hold']) }}</div><div class="v num" data-bal-mask aria-hidden="true">••••••</div><div class="s">Released after the hold ends</div></div>
        <div class="glass kpi"><span class="lbl">Ready to pay out</span><div class="v num" data-bal-amt>{{ \App\Support\Money::format($totals['ready']) }}</div><div class="v num" data-bal-mask aria-hidden="true">••••••</div><div class="s">Going to your payout method</div></div>
        <div class="glass kpi"><span class="lbl">Paid out</span><div class="v num" data-bal-amt>{{ \App\Support\Money::format($totals['paid']) }}</div><div class="v num" data-bal-mask aria-hidden="true">••••••</div><div class="s">All time</div></div>
        <div class="glass kpi"><span class="lbl">Held in escrow (as brand)</span><div class="v num" data-bal-amt>{{ \App\Support\Money::format($totals['escrow_held']) }}</div><div class="v num" data-bal-mask aria-hidden="true">••••••</div><div class="s">Funds you've put into deals</div></div>
    </div>

    <section class="glass panel" style="margin-top:16px">
        <h3>Payouts to you</h3>
        @forelse ($payouts as $payout)
            <div class="irow">
                <div class="f1"><div class="b">{{ $payout->deal?->title ?? 'Payout' }}</div>
                    <div class="xs mute">@if ($payout->status === 'held' && $payout->hold_release_at)Releases {{ $payout->hold_release_at->format('M j') }}@elseif ($payout->paid_at)Paid {{ $payout->paid_at->format('M j, Y') }}@else{{ ucfirst($payout->status) }}@endif</div></div>
                <span class="pill {{ $payout->status === 'paid' ? 'ok' : ($payout->status === 'held' ? 'or' : 'gr') }}">{{ ucfirst($payout->status) }}</span>
                <span class="b num">{{ \App\Support\Money::format((int) $payout->amount_minor, $payout->currency) }}</span>
                @if ($payout->deal)<a class="btn gh sm" href="{{ route('deals.payout', $payout->deal) }}">Details</a>@endif
            </div>
        @empty
            <p class="mute sm" style="padding:10px 0">No payouts yet. When a brand approves your work, the payout shows here with its hold countdown.</p>
        @endforelse
    </section>

    <section class="glass panel" style="margin-top:16px">
        <h3>Escrow on your deals</h3>
        @forelse ($escrow as $hold)
            <div class="irow">
                <div class="f1"><div class="b">{{ $hold->deal?->title ?? 'Deal' }}</div>
                    <div class="xs mute">{{ $hold->deal?->reference }} · held since {{ $hold->held_at?->format('M j') }}</div></div>
                <span class="pill {{ in_array($hold->status, ['released'], true) ? 'ok' : ($hold->status === 'refunded' ? 'gr' : 'or') }}">{{ ucfirst(str_replace('_', ' ', $hold->status)) }}</span>
                <span class="b num">{{ \App\Support\Money::format((int) $hold->amount_minor, $hold->currency) }}</span>
                @if ($hold->deal)<a class="btn gh sm" href="{{ route('deals.show', $hold->deal) }}">Open deal</a>@endif
            </div>
        @empty
            <p class="mute sm" style="padding:10px 0">No escrow yet. Money you fund for a deal is held here until you approve the work.</p>
        @endforelse
    </section>
</x-app-shell>
