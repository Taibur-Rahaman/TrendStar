@props(['hideSearch' => false])
{{-- Guest top bar (public pages). The search form is hidden on list pages
     that have their own search (/creators, /campaigns, /ugc) so each page
     has exactly one search box; everywhere else it stays. --}}
<header class="top">
    <x-logo />
    @unless ($hideSearch)
    <form class="top-search" action="{{ route('creators.index') }}" method="get" role="search" style="flex:1;display:flex;justify-content:center">
        <div class="search" style="width:100%">
            <label class="q">
                <x-icon name="search" :size="16" />
                <span class="sr">Search creators</span>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search creators, niches or cities">
            </label>
            <label class="sf">
                <span class="sr">Niche</span>
                <select name="category">
                    <option value="">Niche</option>
                    @foreach (config('trendstar.categories') as $key => $label)
                        <option value="{{ $key }}" @selected(request('category') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="go" type="submit" aria-label="Search"><x-icon name="search" :size="16" /></button>
        </div>
    </form>
    @endunless
    <a class="btn tx" href="{{ route('campaigns.index') }}">Browse campaigns</a>
    @auth
        <a class="btn tx keep" href="{{ route('dashboard') }}">Dashboard</a>
        <x-avatar :initials="auth()->user()->initials()" :seed="auth()->id()" />
    @else
        <a class="btn tx keep" href="{{ route('login') }}">Log in</a>
        <a class="btn gh" href="{{ route('register', ['as' => 'creator']) }}">Join as creator</a>
        <a class="btn or" href="{{ route('register', ['as' => 'brand']) }}">Hire creators</a>
    @endauth
</header>
