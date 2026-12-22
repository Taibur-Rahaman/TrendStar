<x-layouts.base title="Admin console">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px">Admin console</span>
    <div style="flex:1"></div>
    <a class="btn gh sm" href="{{ route('admin.dashboard') }}">Back to overview</a>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Payouts</h1></div></div>
    @include('admin.partials.nav')

    <div class="glass panel" style="max-width:720px">
        <form method="post" action="{{ route('admin.referral.payouts.aggregate') }}" style="display:flex;gap:8px;align-items:end">
            @csrf
            <div>
                <label class="lbl" for="period">Build monthly totals for</label>
                <input class="input" type="month" name="period" id="period" value="{{ now()->format('Y-m') }}" required>
            </div>
            <button class="btn or" type="submit">Build totals</button>
        </form>
        <p class="xs mute" style="margin-top:8px">Rows finalised within the last {{ (int) config('referral.payout_hold_days', 7) }} day(s) are still on hold and are skipped; run the same month again once the hold has passed. Change the hold under Platform settings.</p>
    </div>

    <div class="glass panel" style="margin-top:16px">
        @forelse ($payouts as $payout)
            <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line)">
                <div>
                    <div class="b">{{ $payout->payee?->name ?? '—' }}</div>
                    <div class="xs mute">{{ $payout->period_month }} · {{ $payout->payout_channel ?? 'no channel yet' }}@if($payout->external_reference) · ref {{ $payout->external_reference }}@endif</div>
                </div>
                <div style="display:flex;gap:8px;align-items:center">
                    <span class="mono b">BDT {{ number_format($payout->total_minor / 100, 2) }}</span>
                    <span class="pill">{{ $payout->status }}</span>
                    @if ($payout->status === 'pending')
                        <form method="post" action="{{ route('admin.referral.payouts.mark-paid', $payout) }}">@csrf
                            <input type="hidden" name="payout_channel" value="bKash">
                            <button class="btn or sm" type="submit">Mark paid</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="mute">No payouts yet. Build a month’s totals first.</p>
        @endforelse

        {{ $payouts->links() }}
    </div>
    <p class="xs mute" style="margin-top:12px">Payouts are recorded here only — the money itself moves through bKash or Nagad outside this screen, and the reference is kept for the record.</p>
</div>
</x-layouts.base>
