<x-layouts.base title="Ledger">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin only</div><h1 style="margin-top:4px">Ledger</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />
    <p class="mute sm" style="margin-top:8px">Per-deal referral snapshots: first referrer 10% on the brand's first completed deal, then 1% flat; position holder flat 10%; total capped at 20% of the deal. Any unallocated cap stays with the platform. This screen records snapshots only — it moves no money.</p>

    @isset($selected)
        <div class="glass panel" style="margin-top:16px;max-width:720px">
            <h3>Deal {{ $selected->deal->reference ?? '—' }}</h3>
            @include('admin.ledger._row', ['row' => $selected])
        </div>
    @endisset

    <div class="glass panel" style="margin-top:16px">
        @forelse ($rows as $row)
            <div style="padding:12px 0;border-top:1px solid var(--line)">
                @include('admin.ledger._row', ['row' => $row])
                <div style="display:flex;gap:8px;margin-top:10px">
                    <a class="btn gh sm" href="{{ route('admin.ledger.show', $row) }}">Details</a>
                    @if ($row->status === 'pending')
                        <form method="post" action="{{ route('admin.ledger.mark-paid', $row) }}">@csrf<button class="btn or sm" type="submit">Mark as paid</button></form>
                    @endif
                </div>
            </div>
        @empty
            <p class="mute" style="padding:16px 0">No ledger rows.</p>
        @endforelse
        <div style="margin-top:16px">{{ $rows->links() }}</div>
    </div>
</div>
</x-layouts.base>
