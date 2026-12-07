<x-admin-page title="Campaigns" label="Admin · Campaigns">
    <div class="glass panel" style="margin-top:16px">
        <form method="get" action="{{ route('admin.campaigns.index') }}" class="row filter-bar" style="gap:10px;flex-wrap:wrap">
            <input class="inp" type="search" name="q" value="{{ $q }}" placeholder="Campaign title" style="max-width:320px" aria-label="Search campaigns">
            <select class="inp" name="status" style="width:160px" aria-label="Status">
                <option value="">Any status</option>
                @foreach ($statuses as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>@endforeach
            </select>
            <button class="btn gh" type="submit"><x-icon name="search" :size="14" />Filter</button>
        </form>
        <p class="sm mute" style="margin-top:10px">Paused and closed campaigns are hidden from Discover and take no new applications.</p>
        <table style="margin-top:10px">
            <thead><tr><th>ID</th><th>Title</th><th>Brand</th><th>Deadline</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($campaigns as $c)
                <tr>
                    <td class="mono">{{ $c->id }}</td>
                    <td class="b">{{ $c->title }}</td>
                    <td class="sm">{{ $c->owner?->name ?? '—' }}</td>
                    <td class="sm">{{ $c->deadline?->format('d M Y') ?? '—' }}</td>
                    <td><span class="pill {{ $c->status === 'open' ? 'ok' : ($c->status === 'paused' ? 'warn' : 'gr') }}">{{ $c->status }}</span></td>
                    <td><a class="btn gh sm" href="{{ route('admin.campaigns.edit', $c) }}">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="mute">No campaigns.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:16px">{{ $campaigns->links() }}</div>
    </div>
</x-admin-page>
