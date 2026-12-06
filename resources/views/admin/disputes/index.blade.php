<x-layouts.base title="Disputes">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Disputes</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />
    <div class="glass panel" style="margin-top:16px">
        <form method="get" action="{{ route('admin.disputes.index') }}" style="display:flex;gap:10px;flex-wrap:wrap">
            <select class="inp" name="status" style="width:200px">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                @endforeach
            </select>
            <button class="btn gh" type="submit">Filter</button>
        </form>
    </div>
    <div class="glass panel" style="margin-top:16px">
        @forelse ($disputes as $dispute)
            <a href="{{ route('admin.disputes.show', $dispute) }}" style="display:block;text-decoration:none;color:inherit;padding:14px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ $dispute->deal->reference ?? 'Deal' }} — {{ ucfirst(str_replace('_', ' ', $dispute->reason)) }}</span><span class="pill {{ $dispute->isResolved() ? 'ok' : 'warn' }}">{{ ucfirst(str_replace('_', ' ', $dispute->status)) }}</span></span>
                <span class="sm mute">{{ $dispute->deal->brand->name ?? '' }} vs {{ $dispute->deal->creator->name ?? '' }} · {{ $dispute->created_at->format('d M Y') }}</span>
            </a>
        @empty
            <p class="mute" style="padding:16px 0">No disputes.</p>
        @endforelse
        <div style="margin-top:16px">{{ $disputes->links() }}</div>
    </div>
</div>
</x-layouts.base>
