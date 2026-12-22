<x-layouts.base title="Admin console">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px">Admin console</span>
    <div style="flex:1"></div>
    <a class="btn gh sm" href="{{ route('admin.dashboard') }}">Back to overview</a>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Position holder — {{ $brand->company_name }}</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />

    <div class="glass panel" style="max-width:720px;margin-top:16px">
        <div class="row sb"><span class="mute">Brand owner</span><span class="b">{{ $brand->user?->name ?? '—' }}</span></div>
        <div class="row sb" style="margin-top:8px"><span class="mute">Signed up with code</span><span class="mono">{{ $brand->referred_by ?? '—' }}</span></div>
        <div class="row sb" style="margin-top:8px"><span class="mute">Current position holder</span><span class="b">{{ $brand->positionHolder?->name ?? '—' }}</span></div>
        <div class="row sb" style="margin-top:8px"><span class="mute">First referrer (not changed here)</span><span>{{ $brand->firstReferrer?->name ?? '—' }}</span></div>
        <div class="row sb" style="margin-top:8px"><span class="mute">Current arrangement since</span><span>{{ $brand->partner_since?->format('j M Y') ?? '—' }}</span></div>
        <p class="xs mute" style="margin-top:12px">This is the only place a partner is changed, and it changes the position holder only — the first referrer is not changed here. Changing the position holder never changes past amounts and never restarts the per-deal rate — that rate follows the brand’s own deal count. One person cannot hold both places for the same brand.</p>

        <form method="post" action="{{ route('admin.referral.partner.reassign', $brand) }}" style="margin-top:16px">
            @csrf
            <label class="lbl" for="partner_user_id">New position holder (user ID)</label>
            <input class="input" type="number" name="partner_user_id" id="partner_user_id" value="{{ $brand->current_position_holder_user_id }}" required>
            <label class="lbl" for="reason" style="margin-top:12px">Reason</label>
            <input class="input" type="text" name="reason" id="reason" value="{{ old('reason') }}">
            <button class="btn or" type="submit" style="margin-top:16px">Update position holder</button>
        </form>
    </div>

    <div class="glass panel" style="max-width:720px;margin-top:16px">
        <h3>History</h3>
        @forelse ($history as $row)
            <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line)">
                <div>
                    <div class="b">{{ $row->partner?->name ?? '—' }}</div>
                    <div class="xs mute">was {{ $row->previousPartner?->name ?? 'nobody' }} · {{ $row->effective_from?->format('j M Y, H:i') }}</div>
                    @if ($row->reason)<div class="xs">{{ $row->reason }}</div>@endif
                </div>
                <span class="xs mute">by {{ $row->changedBy?->name ?? '—' }}</span>
            </div>
        @empty
            <p class="mute">No changes yet.</p>
        @endforelse

        {{ $history->links() }}
    </div>
</div>
</x-layouts.base>
