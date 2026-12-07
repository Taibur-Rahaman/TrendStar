@props(['title', 'label' => 'Admin', 'heading' => null])
{{-- Shared admin page frame for the Brief 8 admin screens: header, nav partial, flash. --}}
<x-layouts.base :title="$title">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap admin-wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">{{ $label }}</div><h1 style="margin-top:4px">{{ $heading ?? $title }}</h1></div>@isset($actions)<div class="row" style="gap:8px;flex-wrap:wrap">{{ $actions }}</div>@endisset</div>
    @include('admin.partials.nav')
    <x-flash />
    @if ($errors->any())
        <div class="glass panel" role="alert" style="margin-top:12px;border-color:var(--bad)">
            @foreach ($errors->all() as $error)<p class="sm" style="color:var(--bad)">{{ $error }}</p>@endforeach
        </div>
    @endif
    {{ $slot }}
</div>
</x-layouts.base>
