<x-layouts.base title="Admin console">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin · {{ auth('admin')->user()->name }}</div><h1 style="margin-top:4px">Platform overview</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />
    <div style="height:16px"></div>
    <div class="k3">
        @foreach ($stats as $label => $value)
            <div class="glass kpi"><span class="lbl">{{ $label }}</span><div class="v num">{{ number_format($value) }}</div></div>
        @endforeach
    </div>
    <div class="glass panel" style="margin-top:16px;max-width:560px">
        <h3>Commission rules</h3>
        @foreach ($rules as $label => $value)
            <div class="row sb" style="padding:11px 0;border-top:1px solid var(--line);margin-top:6px"><span class="mute">{{ $label }}</span><span class="mono sm b">{{ $value }}</span></div>
        @endforeach
        <p class="xs mute" style="margin-top:12px">Live values — edit them on the <a href="{{ route('admin.settings.commission.index') }}">commission settings</a> page.</p>
    </div>
    @isset($queue)
    <div class="glass panel" style="margin-top:16px;max-width:560px">
        <h3>Queues needing attention</h3>
        <div class="row sb" style="padding:11px 0;border-top:1px solid var(--line);margin-top:6px"><span class="mute">Pending bio checks</span><a class="mono sm b" href="{{ route('admin.verification.index') }}">{{ number_format($queue['Pending bio checks']) }}</a></div>
        <div class="row sb" style="padding:11px 0;border-top:1px solid var(--line);margin-top:6px"><span class="mute">Open CRM issues</span><a class="mono sm b" href="{{ route('admin.crm.index') }}">{{ number_format($queue['Open CRM issues']) }}</a></div>
        <div class="row sb" style="padding:11px 0;border-top:1px solid var(--line);margin-top:6px"><span class="mute">Open disputes</span><a class="mono sm b" href="{{ route('admin.disputes.index') }}">{{ number_format($queue['Open disputes']) }}</a></div>
        <div class="row sb" style="padding:11px 0;border-top:1px solid var(--line);margin-top:6px"><span class="mute">Unverified payout methods</span><a class="mono sm b" href="{{ route('admin.verification.index') }}">{{ number_format($queue['Unverified payout methods']) }}</a></div>
    </div>
    @endisset
    @isset($notices)
    <div class="glass panel" style="margin-top:16px;max-width:560px">
        <div class="row sb"><h3>System notices</h3>
            @if ($notices->isNotEmpty())
                <form method="post" action="{{ route('admin.notifications.read') }}">@csrf<button class="btn gh sm" type="submit">Mark all read</button></form>
            @endif
        </div>
        @forelse ($notices as $n)
            <div style="padding:11px 0;border-top:1px solid var(--line);margin-top:6px">
                <div class="sm">{{ $n->data['message'] ?? ($n->data['type'] ?? 'System notice') }}</div>
                <div class="xs mute" style="margin-top:4px">{{ $n->created_at->diffForHumans() }}@if (! empty($n->data['url'])) · <a href="{{ $n->data['url'] }}">Open</a>@endif</div>
            </div>
        @empty
            <p class="mute sm" style="padding:10px 0">No unread notices. The daily health check posts here when a job goes stale or fails.</p>
        @endforelse
    </div>
    @endisset
</div>
</x-layouts.base>
