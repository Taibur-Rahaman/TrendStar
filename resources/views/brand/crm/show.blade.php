<x-app-shell title="Issue" active="Support">
    <div class="hd"><div><div class="lbl">Support · {{ \App\Domain\Crm\CrmIssueStatus::label($issue->status) }}</div><h1 style="margin-top:4px">{{ $issue->title }}</h1></div>
    <a class="btn gh" href="{{ route('brand.crm.index') }}">All issues</a></div>

    <div class="glass panel" style="margin-top:16px;max-width:720px">
        <p class="mute sm">{{ ucfirst($issue->category) }} · {{ ucfirst($issue->priority) }} priority · Opened {{ $issue->created_at->format('d M Y, H:i') }}</p>
        @if ($issue->deal)<p class="sm">Deal: <span class="mono">{{ $issue->deal->reference }}</span> — {{ $issue->deal->title }}</p>@endif
        @if ($issue->campaign)<p class="sm">Campaign: {{ $issue->campaign->title }}</p>@endif
        <p style="margin-top:12px">{{ $issue->body }}</p>

        @if ($canClose)
            <form method="post" action="{{ route('brand.crm.update', $issue) }}" style="margin-top:16px">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="closed">
                <button class="btn gh sm" type="submit">Close this issue</button>
            </form>
        @endif
    </div>

    <div class="glass panel" style="margin-top:16px;max-width:720px">
        <h3>Replies</h3>
        @forelse ($comments as $comment)
            <div style="padding:12px 0;border-top:1px solid var(--line)">
                <div class="sm"><span class="b">{{ $comment->authorName() }}</span> <span class="mute">· {{ $comment->created_at->format('d M Y, H:i') }}</span></div>
                <p style="margin-top:6px">{{ $comment->body }}</p>
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No replies yet.</p>
        @endforelse
        <form method="post" action="{{ route('crm.comments.store', $issue) }}" style="margin-top:12px">
            @csrf
            <div class="fld">
                <label for="body">Add a reply</label>
                <textarea class="inp" id="body" name="body" required></textarea>
                @error('body')<div class="ferr">{{ $message }}</div>@enderror
            </div>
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
</x-app-shell>
