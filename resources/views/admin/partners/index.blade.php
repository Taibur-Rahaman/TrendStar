<x-layouts.base title="Partners">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin only</div><h1 style="margin-top:4px">Partner history</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />
    <p class="mute sm" style="margin-top:8px">Read-only history. Only an admin sets or changes a partner, and only on each brand's own partner page below — there is no partner-change form on this page. A change applies to future deals and never resets the first-deal rate — the rate follows the brand's completed-deal count.</p>

    @isset($selectedBrand)
        <div class="glass panel" style="margin-top:16px;max-width:720px">
            <h3>{{ $selectedBrand->company_name }}</h3>
            <p class="mute sm" style="margin-top:8px">Showing partner history for this brand only.</p>
        </div>
    @endisset

    <div class="glass panel" style="margin-top:16px;max-width:720px">
        <h3>Change a position holder</h3>
        <p class="sm mute" style="margin-top:8px">The position holder is changed on each brand's own partner page — pick a brand below. That page does not change the first referrer. Past deals keep the partner they had, and the per-deal rate keeps following the brand's deal count.</p>
        @isset($selectedBrand)
            <a class="btn or" style="margin-top:14px" href="{{ route('admin.referral.partner.show', $selectedBrand) }}">Open partner page for {{ $selectedBrand->company_name }}</a>
        @endisset
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>History</h3>
        @forelse ($history as $entry)
            <div style="padding:12px 0;border-top:1px solid var(--line)">
                <span class="b">{{ $entry->brandProfile->company_name ?? '—' }}</span>
                <span class="sm mute"> · {{ $entry->partner->name ?? '—' }} ({{ str_replace('_', ' ', $entry->partner_role) }}) · {{ $entry->from_date->format('d M Y') }} → {{ $entry->to_date?->format('d M Y') ?? 'present' }} · Changed by {{ $entry->changedBy->name ?? '—' }}</span>
                @if ($entry->change_reason)<p class="sm" style="margin-top:6px">{{ $entry->change_reason }}</p>@endif
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No partner history yet.</p>
        @endforelse
        <div style="margin-top:16px">{{ $history->links() }}</div>
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>Brands</h3>
        @forelse ($brands as $brand)
            <div style="padding:10px 0;border-top:1px solid var(--line)">
                <a href="{{ route('admin.referral.partner.show', $brand) }}">{{ $brand->company_name }}</a>
                <a class="sm mute" style="margin-left:10px" href="{{ route('admin.partners.show', $brand) }}">History</a>
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No brands yet.</p>
        @endforelse
    </div>
</div>
</x-layouts.base>
