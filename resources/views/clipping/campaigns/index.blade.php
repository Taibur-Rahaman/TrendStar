<x-app-shell title="Clipping campaigns" active="Clipping campaigns">
    <div class="hd"><div><div class="lbl">Pay per view</div><h1 style="margin-top:4px">Clipping campaigns</h1></div><a class="btn or" href="{{ route('clipping.campaigns.create') }}">Post a clipping campaign</a></div>
    <div class="glass panel">
        @forelse ($campaigns as $campaign)
            <a class="irow" href="{{ route('clipping.campaigns.show', $campaign) }}" style="{{ $loop->first ? 'border-top:0' : '' }}">
                <div class="f1">
                    <div class="row gap8"><span class="b">{{ $campaign->title }}</span><span class="pill gr">{{ ucfirst($campaign->status) }}</span></div>
                    <div class="xs mute">{{ config('trendstar.categories')[$campaign->category] ?? $campaign->category }} · {{ \App\Support\Money::format((int) $campaign->clipping_rate_per_1000_minor, $campaign->currency) }} per 1,000 views · Budget {{ \App\Support\Money::format((int) $campaign->budget_max_minor, $campaign->currency) }} · {{ $campaign->applications_count }} {{ \Illuminate\Support\Str::plural('applicant', $campaign->applications_count) }}</div>
                </div>
                <span class="xs mute">{{ $campaign->created_at->diffForHumans() }}</span>
                <x-icon name="chevron-right" :size="16" />
            </a>
        @empty
            <div class="empty">No clipping campaigns yet. Post your first video and pay creators per 1,000 views.</div>
        @endforelse
    </div>
</x-app-shell>
