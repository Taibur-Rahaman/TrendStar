@props(['campaign'])
@php
    $brand = $campaign->owner?->brandProfile;
    $brandName = $brand?->company_name ?? $campaign->owner?->name;
    $initials = $brand?->initials() ?? $campaign->owner?->initials();
    $categories = config('trendstar.categories');
@endphp
<article class="glass camp">
    <div class="row sb">
        <div class="row gap10">
            <x-avatar :initials="$initials" :seed="$campaign->user_id" />
            <div>
                <div class="b sm">{{ $brandName }}</div>
                <div class="xs mute">{{ $categories[$campaign->category] ?? ucfirst($campaign->category) }} · Posted {{ $campaign->created_at->diffForHumans() }}</div>
            </div>
        </div>
        <span class="pill or"><x-icon name="lock" :size="14" />Escrow on hire</span>
        @if ($campaign->isFeatured())<span class="pill or">Featured</span>@endif
    </div>
    <h3>{{ $campaign->title }}</h3>
    <div class="dl">
        @foreach ($campaign->deliverables ?? [] as $d)<span class="pill gr">{{ $d }}</span>@endforeach
    </div>
    <div class="kv">
        <div><div class="lbl">Budget</div><div class="v num">{{ \App\Support\Money::range((int) $campaign->budget_min_minor, (int) $campaign->budget_max_minor, $campaign->currency) }}</div></div>
        <div><div class="lbl">Deadline</div><div class="v">{{ $campaign->deadline?->format('M j') ?? 'Flexible' }}</div></div>
        <div><div class="lbl">Applicants</div><div class="v">{{ $campaign->applications_count ?? 0 }}</div></div>
    </div>
    <div class="row gap8" style="margin-top:16px">
        <a class="btn gh sm" style="flex:1;justify-content:center" href="{{ route('campaigns.show', $campaign) }}">View brief</a>
        @if ($campaign->isOwnedBy(auth()->user()))
            <span class="btn gh sm" style="flex:1;justify-content:center;color:var(--mute)" title="You cannot apply to your own campaign"><x-icon name="lock" :size="14" />Your campaign</span>
        @else
            <a class="btn dk sm" style="flex:1;justify-content:center" href="{{ route('campaigns.show', $campaign) }}#apply">Apply <x-icon name="arrow-right" :size="14" /></a>
        @endif
    </div>
</article>
