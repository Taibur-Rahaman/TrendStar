<x-layouts.base title="Verification queue">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Verification queue</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />
    <div class="k3" style="margin-top:16px">
        @foreach ($counts as $label => $value)
            <div class="glass kpi"><span class="lbl">{{ $label }}</span><div class="v num">{{ number_format($value) }}</div></div>
        @endforeach
    </div>

    @isset($selectedBio)
        <div class="glass panel" style="margin-top:16px;max-width:720px">
            <h3>Bio check detail — {{ ucfirst($selectedBio->platform) }} · {{ $selectedBio->handle }}</h3>
            <p class="mute sm" style="margin-top:8px">Creator: {{ $selectedBio->creatorProfile->user->name ?? '—' }} · Method: {{ $selectedBio->method }} · Status: {{ ucfirst($selectedBio->status) }} · Badge: {{ $selectedBio->badgeLabel() }} · Checks used: {{ $selectedBio->checks_used }} of 10</p>
            @if ($selectedBio->screenshot_path)<p class="sm" style="margin-top:8px">Screenshot: <span class="mono">{{ $selectedBio->screenshot_path }}</span></p>@endif
            @if ($selectedBio->admin_note)<p class="sm" style="margin-top:8px">Admin note: {{ $selectedBio->admin_note }}</p>@endif
        </div>
    @endisset

    <div class="glass panel" style="margin-top:16px">
        <h3>Bio checks awaiting review</h3>
        @forelse ($bio as $record)
            <div style="padding:12px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ ucfirst($record->platform) }} · {{ $record->handle }}</span><span class="pill blue">{{ ucfirst($record->status) }}</span></span>
                <span class="sm mute">{{ $record->creatorProfile->user->name ?? '—' }} · {{ $record->method }} · Expires {{ $record->expires_at->format('d M Y, H:i') }}</span>
                <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap">
                    <form method="post" action="{{ route('admin.verification.approve') }}">@csrf<input type="hidden" name="type" value="bio"><input type="hidden" name="id" value="{{ $record->id }}"><button class="btn or sm" type="submit">Approve</button></form>
                    <form method="post" action="{{ route('admin.verification.reject') }}">@csrf<input type="hidden" name="type" value="bio"><input type="hidden" name="id" value="{{ $record->id }}"><input class="inp" name="reason" placeholder="Reason (required)" required style="width:220px;height:30px"><button class="btn gh sm" type="submit">Reject</button></form>
                    <a class="btn gh sm" href="{{ route('admin.verification.show', $record) }}">Details</a>
                </div>
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No bio checks waiting.</p>
        @endforelse
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>Phone verifications</h3>
        @forelse ($phones as $phone)
            <div style="padding:12px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ $phone->user->name ?? '—' }} · {{ $phone->phone }}</span><span class="pill blue">{{ ucfirst($phone->status) }}</span></span>
                <span class="sm mute">Channel: {{ $phone->channel }} · Attempts: {{ $phone->attempts }}</span>
                <div style="display:flex;gap:8px;margin-top:10px">
                    <form method="post" action="{{ route('admin.verification.approve') }}">@csrf<input type="hidden" name="type" value="phone"><input type="hidden" name="id" value="{{ $phone->id }}"><button class="btn or sm" type="submit">Approve</button></form>
                    <form method="post" action="{{ route('admin.verification.reject') }}">@csrf<input type="hidden" name="type" value="phone"><input type="hidden" name="id" value="{{ $phone->id }}"><input class="inp" name="reason" placeholder="Reason (required)" required style="width:220px;height:30px"><button class="btn gh sm" type="submit">Reject</button></form>
                </div>
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No phones waiting.</p>
        @endforelse
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>Payout methods</h3>
        @forelse ($payouts as $payout)
            <div style="padding:12px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ $payout->user->name ?? '—' }} · {{ ucfirst($payout->type) }}</span><span class="pill warn">Unverified</span></span>
                <span class="sm mute">{{ $payout->label ?? 'Payout method' }} · {{ $payout->currency }}</span>
                <div style="display:flex;gap:8px;margin-top:10px">
                    <form method="post" action="{{ route('admin.verification.approve') }}">@csrf<input type="hidden" name="type" value="payout"><input type="hidden" name="id" value="{{ $payout->id }}"><button class="btn or sm" type="submit">Approve</button></form>
                    <form method="post" action="{{ route('admin.verification.reject') }}">@csrf<input type="hidden" name="type" value="payout"><input type="hidden" name="id" value="{{ $payout->id }}"><input class="inp" name="reason" placeholder="Reason (required)" required style="width:220px;height:30px"><button class="btn gh sm" type="submit">Reject</button></form>
                </div>
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No payout methods waiting.</p>
        @endforelse
    </div>
</div>
</x-layouts.base>
