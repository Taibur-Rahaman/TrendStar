<x-layouts.base title="Live campaigns">
<x-guest-topbar :hide-search="true" />
<div class="wrap" style="padding-bottom:48px">
    <form method="get" action="{{ route('campaigns.index') }}" class="row gap8 filter-bar" role="search" style="margin-bottom:16px">
        <input class="inp" type="search" name="q" value="{{ $q ?? '' }}" placeholder="Search campaigns" style="max-width:320px">
        <input class="inp" type="number" name="budget_max" value="{{ $budget_max ?? '' }}" placeholder="Max budget (BDT)" min="100" style="max-width:180px">
        <button class="btn or" type="submit">Search</button>
    </form>
    <nav class="chips" aria-label="Categories">
        <a class="chip {{ $category ? '' : 'on' }}" href="{{ route('campaigns.index') }}">All</a>
        @foreach (config('trendstar.categories') as $key => $label)
            <a class="chip {{ $category === $key ? 'on' : '' }}" href="{{ route('campaigns.index', ['category' => $key]) }}">{{ $label }}</a>
        @endforeach
    </nav>
    <div class="h-sec" style="margin-top:20px"><h2>Live campaigns</h2><span class="mute sm">{{ $campaigns->total() }} open</span></div>
    <div class="grid grid3" style="grid-template-columns:repeat(3,1fr)">
        @forelse ($campaigns as $campaign)
            <x-campaign-card :campaign="$campaign" />
        @empty
            <div class="empty" style="grid-column:1/-1">No open campaigns in this category.</div>
        @endforelse
    </div>
    @if ($campaigns->total() > 0 && $campaigns->total() < 3)
        <p class="sm mute" style="margin-top:16px">Only {{ number_format($campaigns->total()) }} open {{ $campaigns->total() === 1 ? 'campaign' : 'campaigns' }} in this category so far.@auth <a class="lnk" href="{{ route('campaigns.create') }}">Post a campaign</a> to add another.@endauth</p>
    @endif
    @if ($campaigns->hasPages())<div class="pagin">{{ $campaigns->links() }}</div>@endif
</div>
</x-layouts.base>
