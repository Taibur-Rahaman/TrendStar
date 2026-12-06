<x-app-shell title="Support" active="Support">
    <div class="hd"><div><div class="lbl">Brand · {{ $brand->company_name }}</div><h1 style="margin-top:4px">Support issues</h1></div>
    <a class="btn or" href="{{ route('brand.crm.create') }}"><x-icon name="plus" :size="16" />New issue</a></div>

    <div class="glass panel" style="margin-top:16px">
        <form method="get" action="{{ route('brand.crm.index') }}" style="display:flex;gap:10px;flex-wrap:wrap">
            <select class="inp" name="status" style="width:170px">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ \App\Domain\Crm\CrmIssueStatus::label($status) }}</option>
                @endforeach
            </select>
            <select class="inp" name="category" style="width:170px">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category }}" @selected(request('category') === $category)>{{ ucfirst($category) }}</option>
                @endforeach
            </select>
            <select class="inp" name="priority" style="width:150px">
                <option value="">All priorities</option>
                @foreach ($priorities as $priority)
                    <option value="{{ $priority }}" @selected(request('priority') === $priority)>{{ ucfirst($priority) }}</option>
                @endforeach
            </select>
            <button class="btn gh" type="submit">Filter</button>
        </form>
    </div>

    <div class="glass panel" style="margin-top:16px">
        @forelse ($issues as $issue)
            <a href="{{ route('brand.crm.show', $issue) }}" style="display:block;text-decoration:none;color:inherit;padding:14px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ $issue->title }}</span><span class="pill {{ $issue->status === 'closed' ? 'gr' : ($issue->status === 'resolved' ? 'ok' : 'blue') }}">{{ \App\Domain\Crm\CrmIssueStatus::label($issue->status) }}</span></span>
                <span class="sm mute">{{ ucfirst($issue->category) }} · {{ ucfirst($issue->priority) }} priority · {{ $issue->created_at->format('d M Y') }}</span>
            </a>
        @empty
            <p class="mute" style="padding:16px 0">No issues yet. Create one when something needs our attention.</p>
        @endforelse
        <div style="margin-top:16px">{{ $issues->links() }}</div>
    </div>
</x-app-shell>
