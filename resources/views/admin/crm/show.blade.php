<x-layouts.base title="Support issue">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin · {{ \App\Domain\Crm\CrmIssueStatus::label($issue->status) }}</div><h1 style="margin-top:4px">{{ $issue->title }}</h1></div>
    <a class="btn gh" href="{{ route('admin.crm.index') }}">All issues</a></div>
    @include('admin.partials.nav')
    <x-flash />
    <div class="glass panel" style="margin-top:16px;max-width:720px">
        <p class="mute sm">Brand: {{ $issue->brandProfile->company_name ?? '—' }} · {{ ucfirst($issue->category) }} · {{ ucfirst($issue->priority) }} priority · Opened {{ $issue->created_at->format('d M Y, H:i') }}</p>
        @if ($issue->deal)<p class="sm">Deal: <span class="mono">{{ $issue->deal->reference }}</span> — {{ $issue->deal->title }}</p>@endif
        @if ($issue->campaign)<p class="sm">Campaign: {{ $issue->campaign->title }}</p>@endif
        <p style="margin-top:12px">{{ $issue->body }}</p>
        <form method="post" action="{{ route('admin.crm.update', $issue) }}" style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            @csrf @method('PATCH')
            <select class="inp" name="status" style="width:200px">
                @foreach ($allowed as $status)
                    <option value="{{ $status }}">{{ \App\Domain\Crm\CrmIssueStatus::label($status) }}</option>
                @endforeach
            </select>
            <input class="inp" name="note" placeholder="Note (optional)" style="width:260px">
            <button class="btn or sm" type="submit">Change status</button>
            @error('status')<div class="ferr">{{ $message }}</div>@enderror
        </form>
        <form method="post" action="{{ route('admin.crm.assign', $issue) }}" style="margin-top:12px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            @csrf
            <select class="inp" name="assigned_admin_id" style="width:200px">
                @foreach ($admins as $admin)
                    <option value="{{ $admin->id }}" @selected($issue->assigned_admin_id === $admin->id)>{{ $admin->name }}</option>
                @endforeach
            </select>
            <button class="btn gh sm" type="submit">Assign</button>
        </form>
    </div>

    <div class="glass panel" style="margin-top:16px;max-width:720px">
        <h3>Thread (internal notes are admin-only)</h3>
        @forelse ($comments as $comment)
            <div style="padding:12px 0;border-top:1px solid var(--line)">
                <div class="sm"><span class="b">{{ $comment->authorName() }}</span> @if ($comment->is_internal)<span class="pill warn">Internal</span>@endif <span class="mute">· {{ $comment->created_at->format('d M Y, H:i') }}</span></div>
                <p style="margin-top:6px">{{ $comment->body }}</p>
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No replies yet.</p>
        @endforelse
        <form method="post" action="{{ route('admin.crm.comments.store', $issue) }}" style="margin-top:12px">
            @csrf
            <div class="fld">
                <label for="body">Add a reply</label>
                <textarea class="inp" id="body" name="body" required></textarea>
                @error('body')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <label class="check"><input type="checkbox" name="is_internal" value="1"> Internal note (never shown to brand or creator)</label>
            <button class="btn or" type="submit" style="margin-top:12px">Send reply</button>
        </form>
    </div>

    <div class="glass panel" style="margin-top:16px;max-width:720px">
        <h3>History</h3>
        @forelse ($issue->history as $entry)
            <div class="sm" style="padding:8px 0;border-top:1px solid var(--line)">{{ $entry->changedByName() }} moved this issue from <span class="mono">{{ $entry->from_status ?? '—' }}</span> to <span class="mono">{{ $entry->to_status }}</span> · {{ $entry->created_at->format('d M Y, H:i') }}</div>
        @empty
            <p class="mute" style="padding:12px 0">No history yet.</p>
        @endforelse
    </div>
</div>
</x-layouts.base>
