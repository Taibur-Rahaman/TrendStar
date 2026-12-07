<x-admin-page title="Users" label="Admin · Accounts">
    <div class="glass panel" style="margin-top:16px">
        <form method="get" action="{{ route('admin.users.index') }}" class="row filter-bar" style="gap:10px;flex-wrap:wrap">
            <input class="inp" type="search" name="q" value="{{ $q }}" placeholder="Name, email, phone or ID" style="max-width:320px" aria-label="Search users">
            <select class="inp" name="standing" style="width:180px" aria-label="Standing">
                <option value="">Any standing</option>
                @foreach (['banned' => 'Banned', 'suspended' => 'Suspended', 'held' => 'On hold'] as $value => $label)
                    <option value="{{ $value }}" @selected($standing === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="btn gh" type="submit"><x-icon name="search" :size="14" />Search</button>
        </form>
        <table style="margin-top:14px">
            <thead><tr><th>ID</th><th>Name</th><th>Contact</th><th>Profiles</th><th>Standing</th><th>Joined</th><th></th></tr></thead>
            <tbody>
            @forelse ($users as $u)
                <tr>
                    <td class="mono">{{ $u->id }}</td>
                    <td class="b">{{ $u->name }}</td>
                    <td class="sm">{{ $u->email ?? $u->phone ?? '—' }}</td>
                    <td class="sm">{{ collect([$u->creatorProfile ? 'Creator' : null, $u->brandProfile ? 'Brand' : null])->filter()->implode(' · ') ?: '—' }}</td>
                    <td>@include('admin.users._standing', ['u' => $u])</td>
                    <td class="sm mute">{{ $u->created_at?->format('d M Y') }}</td>
                    <td><a class="btn gh sm" href="{{ route('admin.users.show', $u) }}">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="mute">No users match.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:16px">{{ $users->links() }}</div>
    </div>
</x-admin-page>
