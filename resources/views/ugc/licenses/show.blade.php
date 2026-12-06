<x-layouts.base :title="'Licence — ' . $license->listing->title">
<x-guest-topbar />
<x-flash />
<div class="wrap" style="max-width:720px;padding-top:28px;padding-bottom:48px">
    <div class="glass panel" style="padding:28px">
        <div class="xs mute">Licence · {{ $license->license_type === 'exclusive' ? 'Exclusive' : 'Non-exclusive' }} · Deal {{ $license->deal->reference }}</div>
        <h1 style="font-size:26px;margin:10px 0">{{ $license->listing->title }}</h1>
        <div class="kv">
            <div><div class="lbl">Price paid</div><div class="v">{{ \App\Support\Money::format((int) $license->deal->amount_minor, $license->deal->currency) }}</div></div>
            <div><div class="lbl">File delivered</div><div class="v">{{ $license->file_delivered_at?->format('M j, Y H:i') ?? '—' }}</div></div>
            <div><div class="lbl">Payout release</div><div class="v">{{ $license->deal->payout_release_at?->format('M j, Y') ?? '—' }}</div></div>
            <div><div class="lbl">Deal status</div><div class="v">{{ ucfirst(str_replace('_', ' ', $license->deal->status)) }}</div></div>
        </div>
        <div style="margin-top:20px"><a class="btn or" href="{{ route('ugc.download', $license) }}">Download video</a></div>
        <p class="xs mute" style="margin-top:12px">This download link is only for you as the buying brand.</p>
    </div>
</div>
</x-layouts.base>
