@php
    // Status pill: colour + human label per campaign status.
    $campaignPills = [
        'open' => ['ok', 'Open'],
        'paused' => ['warn', 'Paused'],
        'closed' => ['gr', 'Closed'],
    ];
@endphp
<x-app-shell title="Clipping campaigns" active="Clipping campaigns">
    <div class="hd"><div><div class="lbl">Pay per view</div><h1 style="margin-top:4px">Clipping campaigns</h1></div><a class="btn or" href="{{ route('clipping.campaigns.create') }}"><x-icon name="plus" :size="16" />Post a clipping campaign</a></div>
    <div class="glass panel">
        @forelse ($campaigns as $campaign)
            <a class="irow" href="{{ route('clipping.campaigns.show', $campaign) }}" style="{{ $loop->first ? 'border-top:0' : '' }}">
                <div class="f1">
                    <div class="row gap8"><span class="b">{{ $campaign->title }}</span><span class="pill {{ ($campaignPills[$campaign->status][0] ?? 'gr') }}">{{ $campaignPills[$campaign->status][1] ?? ucfirst($campaign->status) }}</span></div>
                    <div class="xs mute">{{ config('trendstar.categories')[$campaign->category] ?? \Illuminate\Support\Str::headline($campaign->category) }} · {{ $campaign->applications_count }} {{ \Illuminate\Support\Str::plural('applicant', $campaign->applications_count) }}@if ($campaign->deadline) · Ends {{ $campaign->deadline->format('M j, Y') }}@endif</div>
                </div>
                <div style="text-align:right;flex:none">
                    <div class="b num">{{ \App\Support\Money::format((int) $campaign->clipping_rate_per_1000_minor, $campaign->currency) }} per 1,000 views</div>
                    <div class="xs mute">Budget {{ \App\Support\Money::format((int) $campaign->budget_max_minor, $campaign->currency) }}</div>
                </div>
                <span class="xs mute">{{ $campaign->created_at->diffForHumans() }}</span>
                <x-icon name="chevron-right" :size="16" />
            </a>
        @empty
            <div class="empty">
                <p style="margin:0 0 14px">No clipping campaigns yet. Post your first clipping campaign and pay creators per 1,000 views.</p>
                <a class="btn or" href="{{ route('clipping.campaigns.create') }}"><x-icon name="plus" :size="16" />Post a clipping campaign</a>
            </div>
        @endforelse
    </div>
    <div style="margin-top:16px">{{ $campaigns->links() }}</div>
</x-app-shell>
