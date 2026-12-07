<x-layouts.base title="Monitor">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin · Monitor</div><h1 style="margin-top:4px">Campaign and payment monitor</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />

    @isset($selectedDeal)
        <div class="glass panel" style="margin-top:16px;max-width:720px">
            <div class="row sb" style="gap:10px;flex-wrap:wrap"><h3>Deal {{ $selectedDeal->reference }}</h3><a class="btn gh sm" href="{{ route('admin.deals.show', $selectedDeal) }}"><x-icon name="sliders-horizontal" :size="14" />Deal controls</a></div>
            <p class="mute sm" style="margin-top:8px">{{ $selectedDeal->title }} · Amount: {{ \App\Support\Money::format((int) $selectedDeal->amount_minor, $selectedDeal->currency) }} · Status: {{ $selectedDeal->status }}</p>
            @if ($identityFlag)
                <p style="margin-top:12px"><span class="pill bad">Shared identity flag</span> <span class="sm">{{ $identityReason }}</span></p>
            @else
                <p class="sm mute" style="margin-top:12px">No shared phone or payout account on the two sides of this deal.</p>
            @endif
            <h3 style="margin-top:20px">Escrow holds</h3>
            @forelse ($holds as $hold)
                <div class="sm" style="padding:8px 0;border-top:1px solid var(--line)">{{ $hold->status }} · {{ \App\Support\Money::format((int) $hold->amount_minor, $hold->currency) }} · Release: {{ $hold->hold_release_at?->format('d M Y, H:i') ?? '—' }}</div>
            @empty
                <p class="mute sm" style="padding:8px 0">No escrow holds recorded.</p>
            @endforelse
            <h3 style="margin-top:20px">Disputes</h3>
            @forelse ($disputes as $dispute)
                <div class="sm" style="padding:8px 0;border-top:1px solid var(--line)">{{ ucfirst(str_replace('_', ' ', $dispute->status)) }} — {{ ucfirst(str_replace('_', ' ', $dispute->reason)) }}</div>
            @empty
                <p class="mute sm" style="padding:8px 0">No disputes on this deal.</p>
            @endforelse
        </div>
    @endisset

    <div class="glass panel" style="margin-top:16px">
        <h3>Deals</h3>
        <form method="get" action="{{ route('admin.monitor.index') }}" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
            <select class="inp" name="status" style="width:180px">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
                @endforeach
            </select>
            <button class="btn gh" type="submit">Filter</button>
        </form>
        @forelse ($deals as $deal)
            <a href="{{ route('admin.monitor.show', $deal) }}" style="display:block;text-decoration:none;color:inherit;padding:14px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ $deal->reference }} — {{ $deal->title }}</span><span class="pill blue">{{ $deal->status }}</span></span>
                <span class="sm mute">{{ $deal->brand->name ?? '' }} → {{ $deal->creator->name ?? '' }} · {{ \App\Support\Money::format((int) $deal->amount_minor, $deal->currency) }} · Hold release: {{ $deal->payout_release_at?->format('d M Y') ?? '—' }}</span>
            </a>
        @empty
            <p class="mute" style="padding:16px 0">No deals.</p>
        @endforelse
        <div style="margin-top:16px">{{ $deals->links() }}</div>
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>Campaigns</h3>
        @forelse ($campaigns as $campaign)
            <div style="padding:12px 0;border-top:1px solid var(--line)">
                <a class="b" href="{{ route('admin.campaigns.edit', $campaign) }}">{{ $campaign->title }}</a>
                <span class="sm mute"> · {{ $campaign->owner->name ?? '—' }} · {{ $campaign->status }} · {{ \App\Support\Money::range((int) $campaign->budget_min_minor, (int) $campaign->budget_max_minor, $campaign->currency) }}</span>
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No campaigns.</p>
        @endforelse
    </div>
</div>
</x-layouts.base>
