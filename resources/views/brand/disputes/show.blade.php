<x-app-shell title="Dispute" active="Disputes">
    <div class="hd"><div><div class="lbl">Dispute · {{ ucfirst(str_replace('_', ' ', $dispute->status)) }}</div><h1 style="margin-top:4px">{{ $dispute->deal->reference }} — {{ ucfirst(str_replace('_', ' ', $dispute->reason)) }}</h1></div>
    <a class="btn gh" href="{{ route('brand.disputes.index') }}">All disputes</a></div>
    <div class="glass panel" style="margin-top:16px;max-width:720px">
        <p class="mute sm">Deal: {{ $dispute->deal->title }} · Opened {{ $dispute->created_at->format('d M Y, H:i') }}</p>
        <p style="margin-top:12px">{{ $dispute->description }}</p>
        @if ($dispute->resolution)
            <h3 style="margin-top:20px">Resolution</h3>
            <p style="margin-top:8px">{{ $dispute->resolution }}</p>
            @if ($dispute->refund_amount_minor !== null)
                <p class="sm mono" style="margin-top:8px">Refund: {{ \App\Support\Money::format((int) $dispute->refund_amount_minor, $dispute->currency) }}</p>
            @endif
        @endif
        @if ($dispute->admin_note)
            <h3 style="margin-top:20px">Note from TrendStar</h3>
            <p style="margin-top:8px">{{ $dispute->admin_note }}</p>
        @endif
    </div>
</x-app-shell>
