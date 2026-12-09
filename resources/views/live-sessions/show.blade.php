<x-app-shell title="Live session">
    <div class="hd">
        <div>
            <div class="lbl">Live Selling / Page Takeover</div>
            <h1 style="margin-top:4px">{{ $session->title }}</h1>
            <div class="s">{{ $session->brand->name }} with {{ $session->creator->name }} — {{ $session->scheduled_at->format('l, F j, Y g:i A') }}</div>
        </div>
        <span class="pill {{ $session->status === 'live' ? 'or' : 'gr' }}">{{ ucfirst($session->status) }}</span>
    </div>

    <div class="k3">
        <div class="glass kpi"><span class="lbl">Flat fee</span><div class="v">{{ number_format($session->flat_fee_minor / 100, 2) }} {{ $session->currency }}</div><div class="s">30% platform cut, 7-day hold after approval</div></div>
        <div class="glass kpi"><span class="lbl">Affiliate rate</span><div class="v">{{ $session->affiliateRate() }}%</div><div class="s">Promo-code and link sales</div></div>
        <div class="glass kpi"><span class="lbl">Deal</span><div class="v">{{ $session->deal->reference ?? '—' }}</div><div class="s">Status: {{ $session->deal->status ?? '—' }}</div></div>
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>Products</h3>
        @forelse ($session->products as $product)
            <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line)">
                <span class="b">{{ $product->name }}</span>
                <span>{{ $product->price_minor !== null ? number_format($product->price_minor / 100, 2).' '.$session->currency : 'Price on request' }}</span>
            </div>
        @empty
            <div class="empty" style="margin-top:10px">No products listed.</div>
        @endforelse
        @if ($session->takeover_instructions)
            <h3 style="margin-top:16px">Takeover instructions</h3>
            <p>{{ $session->takeover_instructions }}</p>
        @endif
    </div>

    @if ($session->status === 'completed')
        <div class="glass panel" style="margin-top:16px">
            <h3>Session report</h3>
            <div class="k3">
                <div class="glass kpi"><span class="lbl">Views</span><div class="v">{{ number_format($session->report_views) }}</div></div>
                <div class="glass kpi"><span class="lbl">Comments</span><div class="v">{{ number_format($session->report_comments) }}</div></div>
                <div class="glass kpi"><span class="lbl">Sales</span><div class="v">{{ number_format($session->report_sales) }}</div></div>
            </div>
            @if ($session->report_notes)<p style="margin-top:12px">{{ $session->report_notes }}</p>@endif
            <div class="s" style="margin-top:8px">Payout releases {{ $session->deal->payout_release_at?->format('F j, Y') ?? '—' }}.</div>
        </div>
    @endif

    <div class="glass panel" style="margin-top:16px">
        <h3>Affiliate sales</h3>
        @forelse ($session->affiliateSales as $sale)
            <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line)">
                <span>Sale {{ number_format($sale->sale_amount_minor / 100, 2) }} {{ $sale->currency }} at {{ $sale->rate_percent }}%</span>
                <span class="b">Creator net {{ number_format($sale->creator_net_minor / 100, 2) }} {{ $sale->currency }}</span>
            </div>
        @empty
            <div class="empty" style="margin-top:10px">No affiliate sales recorded yet.</div>
        @endforelse

        @if (in_array($session->status, ['live', 'completed'], true))
            <form method="post" action="{{ route('live-sessions.sales.store', $session) }}" style="display:flex;gap:10px;margin-top:14px">
                @csrf
                <input type="number" name="sale_amount" placeholder="Sale amount (BDT)" required min="1" style="flex:1">
                <input type="text" name="order_reference" placeholder="Order / payment reference" required maxlength="255" style="flex:1">
                <button class="btn or" type="submit">Record sale</button>
            </form>
        @endif
    </div>

    <div style="display:flex;gap:10px;margin-top:16px;flex-wrap:wrap">
        @if ($session->status === 'scheduled')
            <form method="post" action="{{ route('live-sessions.escrow', $session) }}">@csrf<button class="btn or" type="submit">Mark escrowed</button></form>
        @endif
        @if ($session->status === 'escrowed')
            <form method="post" action="{{ route('live-sessions.start', $session) }}">@csrf<button class="btn or" type="submit">Go live</button></form>
        @endif
        @if ($session->status === 'live')
            <form method="post" action="{{ route('live-sessions.complete', $session) }}" style="display:flex;gap:10px;flex-wrap:wrap">
                @csrf
                <input type="number" name="views" placeholder="Views" required min="0">
                <input type="number" name="comments" placeholder="Comments" required min="0">
                <input type="number" name="sales" placeholder="Sales" required min="0">
                <input type="text" name="notes" placeholder="Notes (optional)" maxlength="2000">
                <button class="btn or" type="submit">Complete with report</button>
            </form>
        @endif
        @if (in_array($session->status, ['scheduled', 'escrowed', 'live'], true))
            <form method="post" action="{{ route('live-sessions.cancel', $session) }}">@csrf<button class="btn gh" type="submit">Cancel session</button></form>
        @endif
    </div>
</x-app-shell>
