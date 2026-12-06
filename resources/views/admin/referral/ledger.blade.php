<x-layouts.base title="Admin console">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px">Admin console</span>
    <div style="flex:1"></div>
    <a class="btn gh sm" href="{{ route('admin.dashboard') }}">Back to overview</a>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Ledger</h1></div></div>

    @if (isset($ledger))
        <div class="glass panel" style="max-width:720px">
            <div class="row sb"><span class="mute">Deal</span><span class="mono b">{{ $ledger->deal?->reference ?? $ledger->deal_id }}</span></div>
            <div class="row sb" style="margin-top:8px"><span class="mute">Brand</span><span class="b">{{ $ledger->brandProfile?->company_name ?? '—' }}</span></div>
            <div class="row sb" style="margin-top:8px"><span class="mute">Deal number for this brand</span><span class="b">{{ $ledger->deal_number }}</span></div>
            <div class="row sb" style="margin-top:8px"><span class="mute">Deal amount</span><span class="mono b">BDT {{ number_format($ledger->amount_minor / 100, 2) }}</span></div>
            <div class="row sb" style="margin-top:8px"><span class="mute">First share</span><span class="mono">BDT {{ number_format($ledger->first_minor / 100, 2) }} ({{ $ledger->first_bps }} bps)</span></div>
            <div class="row sb" style="margin-top:8px"><span class="mute">Second share</span><span class="mono">BDT {{ number_format($ledger->position_minor / 100, 2) }} ({{ $ledger->position_bps }} bps)</span></div>
            <div class="row sb" style="margin-top:8px"><span class="mute">Total</span><span class="mono b">BDT {{ number_format($ledger->total_minor / 100, 2) }}</span></div>
            <div class="row sb" style="margin-top:8px"><span class="mute">Kept by platform</span><span class="mono">BDT {{ number_format($ledger->platform_retained_minor / 100, 2) }}</span></div>
            <div class="row sb" style="margin-top:8px"><span class="mute">Status</span><span class="pill">{{ $ledger->status }}</span></div>
            <div class="row sb" style="margin-top:8px"><span class="mute">Finalised</span><span>{{ $ledger->finalised_at?->format('j M Y, H:i') ?? '—' }}</span></div>
            <p style="margin-top:16px"><a class="btn gh sm" href="{{ route('admin.referral.ledger.index') }}">Back to list</a></p>
        </div>
    @else
        <div class="glass panel">
            @forelse ($ledgers as $row)
                <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line)">
                    <div>
                        <a class="b" href="{{ route('admin.referral.ledger.show', $row) }}">{{ $row->deal?->reference ?? ('Deal #'.$row->deal_id) }}</a>
                        <div class="xs mute">{{ $row->brandProfile?->company_name ?? '—' }} · deal {{ $row->deal_number }} · {{ $row->finalised_at?->format('j M Y') }}</div>
                    </div>
                    <div style="text-align:right">
                        <div class="mono b">BDT {{ number_format($row->total_minor / 100, 2) }}</div>
                        <div class="xs mute">kept BDT {{ number_format($row->platform_retained_minor / 100, 2) }} · {{ $row->status }}</div>
                    </div>
                </div>
            @empty
                <p class="mute">No entries yet.</p>
            @endforelse

            {{ $ledgers->links() }}
        </div>
    @endif
</div>
</x-layouts.base>
