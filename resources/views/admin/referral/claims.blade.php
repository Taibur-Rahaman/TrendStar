<x-layouts.base title="Admin console">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px">Admin console</span>
    <div style="flex:1"></div>
    <a class="btn gh sm" href="{{ route('admin.dashboard') }}">Back to overview</a>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Notes to check</h1></div></div>
    @include('admin.partials.nav')

    <div class="glass panel">
        @forelse ($claims as $claim)
            <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line)">
                <div>
                    <div class="b">{{ $claim->brandProfile?->company_name ?? '—' }} — {{ $claim->claimant_name }}</div>
                    <div class="xs mute">By {{ $claim->claimant?->name ?? '—' }} · {{ $claim->created_at?->format('j M Y') }}@if($claim->score !== null) · match {{ $claim->score }}@endif</div>
                </div>
                <div style="display:flex;gap:8px;align-items:center">
                    <span class="pill">{{ $claim->status }}</span>
                    @if ($claim->status === 'pending')
                        <form method="post" action="{{ route('admin.referral.claims.verify', $claim) }}">@csrf
                            <button class="btn or sm" type="submit">Verify</button>
                        </form>
                        <form method="post" action="{{ route('admin.referral.claims.reject', $claim) }}">@csrf
                            <button class="btn gh sm" type="submit">Reject</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="mute">No notes waiting.</p>
        @endforelse

        {{ $claims->links() }}
    </div>
    <p class="xs mute" style="margin-top:12px">Verify checks the name and phone against what the brand told us when they joined. The brand owner can also confirm directly — pass brand_owner_confirmed when they do.</p>
</div>
</x-layouts.base>
