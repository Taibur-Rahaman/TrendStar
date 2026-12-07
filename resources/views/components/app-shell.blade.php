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
    ];
@endphp
<x-layouts.base :title="$title">
    <header class="top">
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
            <a class="btn or" href="{{ route('campaigns.create') }}"><x-icon name="plus" :size="16" />Post campaign</a>
        @else
            <span class="pill or" style="height:24px">Creator mode</span>
        @endif
        @php $unread = $user->unreadNotifications()->count(); @endphp
        <a class="icb" href="{{ route('messages.index') }}" aria-label="Messages"><x-icon name="message-square" /></a>
        <a class="icb" href="{{ route('settings.index') }}#notifications" aria-label="Notifications{{ $unread ? ' ('.$unread.' unread)' : '' }}"><x-icon name="bell" />@if ($unread)<span class="dot"></span>@endif</a>
        <x-avatar :initials="$user->initials()" :seed="$user->id" />
    </header>
    <div class="shell">
        <nav class="side" aria-label="Main">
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
</x-layouts.base>
