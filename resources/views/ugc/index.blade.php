<x-layouts.base title="UGC Library">
<x-guest-topbar :hide-search="true" />
<x-flash />
<div class="wrap" style="max-width:1100px;padding-top:28px;padding-bottom:48px">
    <div class="row gap10" style="justify-content:space-between;align-items:center">
        <h1 style="font-size:26px;margin:0">UGC Library</h1>
        @auth<a class="btn or" href="{{ route('ugc.create') }}">Upload a video</a>@endauth
    </div>
    <p class="mute" style="margin:8px 0 20px">Ready-made creator videos brands can buy instantly. Non-exclusive licences can be sold more than once; an exclusive licence is sold once and then the listing closes.</p>
    <form method="get" action="{{ route('ugc.index') }}" class="row gap8" style="margin-bottom:20px">
        <input class="inp" type="search" name="q" placeholder="Search videos" value="{{ $term }}" style="flex:1">
        <select class="inp" name="niche" style="max-width:180px">
            <option value="">All niches</option>
            @foreach ($categories as $key => $label)<option value="{{ $key }}" @selected($niche === $key)>{{ $label }}</option>@endforeach
        </select>
        <button class="btn gh" type="submit">Search</button>
    </form>
    @forelse ($listings as $listing)
        <a href="{{ route('ugc.show', $listing) }}" class="glass panel" style="display:block;padding:20px;margin-bottom:12px;text-decoration:none;color:inherit">
            <div class="row gap10" style="justify-content:space-between">
                <div>
                    <div class="b">{{ $listing->title }}</div>
                    <div class="xs mute">{{ config('trendstar.categories')[$listing->niche] ?? $listing->niche }} · {{ $listing->creator->creatorProfile?->display_name ?? $listing->creator->name }}@if ($listing->duration_seconds) · {{ gmdate('i:s', (int) $listing->duration_seconds) }}@endif</div>
                    @if ($listing->description)<p class="mute" style="margin:8px 0 0;line-height:1.5">{{ \Illuminate\Support\Str::limit($listing->description, 140) }}</p>@endif
                </div>
                <div style="text-align:right;white-space:nowrap">
                    <div class="b">{{ \App\Support\Money::format((int) $listing->nonexclusive_price_minor, $listing->currency) }}</div>
                    <div class="xs mute">Non-exclusive</div>
                    @if ($listing->hasExclusivePrice())<div class="xs mute" style="margin-top:4px">Exclusive {{ \App\Support\Money::format((int) $listing->exclusive_price_minor, $listing->currency) }}</div>@endif
                </div>
            </div>
        </a>
    @empty
        <div class="glass panel" style="padding:28px"><p class="mute">No videos in the library yet.</p></div>
    @endforelse
    @if ($listings->total() > 0 && $listings->total() < 3)
        <p class="sm mute" style="margin:4px 0 16px">Only {{ number_format($listings->total()) }} {{ $listings->total() === 1 ? 'video' : 'videos' }} in the library so far.</p>
    @endif
    {{ $listings->links() }}
</div>
</x-layouts.base>
