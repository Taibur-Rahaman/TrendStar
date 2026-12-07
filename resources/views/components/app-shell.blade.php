@props(['title' => null, 'active' => 'Dashboard'])
@php
    $user = auth()->user();
    $mode = $user->active_mode ?? \App\Enums\Mode::Creator;
    $isBrand = $mode === \App\Enums\Mode::Brand;
    $nav = [
        ['layout-dashboard', 'Dashboard', route('dashboard')],
        ['compass', $isBrand ? 'Discover creators' : 'Discover', $isBrand ? route('creators.index') : route('campaigns.index')],
        ['megaphone', 'Campaigns', route('campaigns.index')],
        ['message-square', 'Messages', route('messages.index')],
        ['wallet', 'Wallet', route('wallet.index')],
        $isBrand
            ? ['briefcase', 'Brand profile', route('brand.profile.edit')]
            : ['user', 'My profile', route('creator.profile.edit')],
        $isBrand
            ? ['message-square', 'Support', route('brand.crm.index')]
            : ['shield-check', 'Verification', route('creator.bio.index')],
        $isBrand
            ? ['shield', 'Disputes', route('brand.disputes.index')]
            : ['message-square', 'Support', route('creator.crm.index')],
        ['gift', 'Invite & Earn', route('invite.index')],
    ];
    // Brief 8c light view: joined through an invite link with no profile
    // and no deal yet, so only the invite area and profile set-up show.
    if ($user->isInviteLight()) {
        $nav = [
            ['gift', 'Invite & Earn', route('invite.index')],
            $isBrand
                ? ['briefcase', 'Brand profile', route('brand.profile.edit')]
                : ['user', 'My profile', route('creator.profile.edit')],
        ];
    }
@endphp
<x-layouts.base :title="$title">
    <header class="top">
        {{-- Brief 7: phone menu button (hidden on desktop by CSS) --}}
        <button type="button" class="icb menu-btn" aria-label="Open menu" aria-controls="app-nav" aria-expanded="false" data-nav-open><x-icon name="menu" /></button>
        <x-logo />
        <form action="{{ $isBrand ? route('creators.index') : route('campaigns.index') }}" method="get" class="search" style="margin-left:72px;width:440px;flex:none" role="search">
            <label class="q"><x-icon name="search" :size="16" /><span class="sr">Search</span>
                <input type="search" name="q" placeholder="{{ $isBrand ? 'Search creators' : 'Search campaigns' }}"></label>
        </form>
        <div style="flex:1"></div>
        <div class="mode" role="group" aria-label="Switch mode">
            <form method="post" action="{{ route('mode.update') }}">@csrf
                <button name="mode" value="creator" class="{{ $isBrand ? '' : 'on' }}" @if(! $isBrand) aria-pressed="true" @endif><x-icon name="video" :size="14" />Creator</button>
                <button name="mode" value="brand" class="{{ $isBrand ? 'on' : '' }}" @if($isBrand) aria-pressed="true" @endif><x-icon name="briefcase" :size="14" />Brand</button>
            </form>
        </div>
        @if ($isBrand)
            <span class="pill blue" style="height:24px">Brand mode</span>
            <a class="btn or post-btn" href="{{ route('campaigns.create') }}" aria-label="Post campaign"><x-icon name="plus" :size="16" />Post campaign</a>
        @else
            <span class="pill or" style="height:24px">Creator mode</span>
        @endif
        @php $unread = $user->unreadNotifications()->count(); @endphp
        <a class="icb" href="{{ route('messages.index') }}" aria-label="Messages"><x-icon name="message-square" /></a>
        <a class="icb" href="{{ route('settings.index') }}#notifications" aria-label="Notifications{{ $unread ? ' ('.$unread.' unread)' : '' }}"><x-icon name="bell" />@if ($unread)<span class="dot"></span>@endif</a>
        <x-avatar :initials="$user->initials()" :seed="$user->id" />
    </header>
    <div class="shell">
        <nav class="side" id="app-nav" aria-label="Main">
            {{-- Brief 7: drawer header, shown only when the sidebar is a phone drawer --}}
            <div class="side-head"><x-logo /><button type="button" class="icb" aria-label="Close menu" data-nav-close><x-icon name="x" /></button></div>
            @foreach ($nav as [$icon, $label, $href])
                <a class="nav {{ $label === $active ? 'on' : '' }}" href="{{ $href }}"><x-icon :name="$icon" />{{ $label }}</a>
            @endforeach
            <div style="flex:1"></div>
            <a class="nav" href="{{ route('home') }}"><x-icon name="eye" />View marketplace</a>
            <a class="nav {{ $active === 'Settings' ? 'on' : '' }}" href="{{ route('settings.index') }}"><x-icon name="settings" />Settings</a>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="nav" type="submit"><x-icon name="log-out" />Log out</button></form>
        </nav>
        <main class="main">
            <x-flash />
            {{ $slot }}
        </main>
    </div>
    <div class="nav-scrim" data-nav-close aria-hidden="true"></div>
    <script>
        // Brief 7: open / close the sidebar drawer on phones. No dependencies.
        (() => {
            const body = document.body;
            const opener = document.querySelector('[data-nav-open]');
            const nav = document.getElementById('app-nav');
            if (!opener || !nav) return;
            const set = (open) => {
                body.classList.toggle('nav-open', open);
                opener.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open) { nav.querySelector('.nav')?.focus(); } else { opener.focus(); }
            };
            opener.addEventListener('click', () => set(true));
            document.querySelectorAll('[data-nav-close]').forEach((el) => el.addEventListener('click', () => set(false)));
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && body.classList.contains('nav-open')) set(false); });
            window.matchMedia('(min-width: 721px)').addEventListener('change', (e) => { if (e.matches && body.classList.contains('nav-open')) set(false); });
        })();
    </script>
</x-layouts.base>
