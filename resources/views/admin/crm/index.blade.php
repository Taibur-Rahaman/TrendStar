<x-layouts.base title="Support issues">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Support issues</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />
    <div class="glass panel" style="margin-top:16px">
        <form method="get" action="{{ route('admin.crm.index') }}" style="display:flex;gap:10px;flex-wrap:wrap">
            <select class="inp" name="status" style="width:170px">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ \App\Domain\Crm\CrmIssueStatus::label($status) }}</option>
                @endforeach
            </select>
            <select class="inp" name="priority" style="width:150px">
                <option value="">All priorities</option>
                @foreach ($priorities as $priority)
                    <option value="{{ $priority }}" @selected(request('priority') === $priority)>{{ ucfirst($priority) }}</option>
                @endforeach
            </select>
            <select class="inp" name="category" style="width:170px">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category }}" @selected(request('category') === $category)>{{ ucfirst($category) }}</option>
                @endforeach
            </select>
            <button class="btn gh" type="submit">Filter</button>
        </form>
    </div>
    <div class="glass panel" style="margin-top:16px">
        @forelse ($issues as $issue)
            <a href="{{ route('admin.crm.show', $issue) }}" style="display:block;text-decoration:none;color:inherit;padding:14px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ $issue->title }}</span><span class="pill {{ $issue->status === 'closed' ? 'gr' : ($issue->status === 'resolved' ? 'ok' : 'blue') }}">{{ \App\Domain\Crm\CrmIssueStatus::label($issue->status) }}</span></span>
                <span class="sm mute">{{ $issue->brandProfile->company_name ?? '—' }} · {{ ucfirst($issue->category) }} · {{ ucfirst($issue->priority) }} · {{ $issue->created_at->format('d M Y') }}</span>
            </a>
        @empty
            <p class="mute" style="padding:16px 0">No issues.</p>
        @endforelse
        <div style="margin-top:16px">{{ $issues->links() }}</div>
    </div>
</div>
</x-layouts.base>
