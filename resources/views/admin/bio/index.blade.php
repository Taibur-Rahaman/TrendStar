<x-layouts.base title="Bio review">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Bio verification review</h1></div>
    <form method="post" action="{{ route('admin.bio.recheck') }}">@csrf<button class="btn gh" type="submit">Run re-check</button></form></div>
    @include('admin.partials.nav')
    <x-flash />
    <div class="glass panel" style="margin-top:16px">
        <form method="get" action="{{ route('admin.bio.index') }}" style="display:flex;gap:10px;flex-wrap:wrap">
            <select class="inp" name="status" style="width:170px">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
            <select class="inp" name="platform" style="width:170px">
                <option value="">All platforms</option>
                @foreach ($platforms as $platform)
                    <option value="{{ $platform }}" @selected(request('platform') === $platform)>{{ ucfirst($platform) }}</option>
                @endforeach
            </select>
            <button class="btn gh" type="submit">Filter</button>
        </form>
    </div>

    @isset($selected)
        <div class="glass panel" style="margin-top:16px;max-width:720px">
            <h3>{{ ucfirst($selected->platform) }} · {{ $selected->handle }}</h3>
            <p class="mute sm" style="margin-top:8px">Creator: {{ $selected->creatorProfile->user->name ?? '—' }} · Method: {{ $selected->method }} · Status: {{ ucfirst($selected->status) }} · Badge: {{ $selected->badgeLabel() }} · Checks used: {{ $selected->checks_used }} of 10 · Expires: {{ $selected->expires_at->format('d M Y, H:i') }} · Re-check due: {{ $selected->recheck_due_at?->format('d M Y') ?? '—' }}</p>
            @if ($selected->screenshot_path)<p class="sm" style="margin-top:8px">Screenshot: <span class="mono">{{ $selected->screenshot_path }}</span></p>@endif
            @if ($selected->admin_note)<p class="sm" style="margin-top:8px">Admin note: {{ $selected->admin_note }}</p>@endif
        </div>
    @endisset

    <div class="glass panel" style="margin-top:16px">
        @forelse ($records as $record)
            <div style="padding:12px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ ucfirst($record->platform) }} · {{ $record->handle }}</span><span class="pill {{ $record->status === 'verified' ? 'ok' : 'blue' }}">{{ $record->badgeLabel() }}</span></span>
                <span class="sm mute">{{ $record->creatorProfile->user->name ?? '—' }} · {{ $record->method }} · {{ ucfirst($record->status) }} · Re-check due: {{ $record->recheck_due_at?->format('d M Y') ?? '—' }}</span>
                <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap">
                    <a class="btn gh sm" href="{{ route('admin.bio.show', $record) }}">Details</a>
                    @if ($record->status === 'pending')
                        <form method="post" action="{{ route('admin.bio.verify', $record) }}">@csrf<button class="btn or sm" type="submit">Verify</button></form>
                        <form method="post" action="{{ route('admin.bio.reject', $record) }}">@csrf<input class="inp" name="reason" placeholder="Reason (required)" required style="width:220px;height:30px"><button class="btn gh sm" type="submit">Reject</button></form>
                    @endif
                </div>
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No bio verifications.</p>
        @endforelse
        <div style="margin-top:16px">{{ $records->links() }}</div>
    </div>
</div>
</x-layouts.base>
