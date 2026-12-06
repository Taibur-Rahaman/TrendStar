<x-app-shell title="Support" active="Support">
    <div class="hd"><div><div class="lbl">Creator</div><h1 style="margin-top:4px">Support issues</h1></div></div>
    <p class="mute sm" style="margin-top:8px">Issues about deals and campaigns you are part of. You can see and reply to them.</p>
    <div class="glass panel" style="margin-top:16px">
        @forelse ($issues as $issue)
            <a href="{{ route('creator.crm.show', $issue) }}" style="display:block;text-decoration:none;color:inherit;padding:14px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ $issue->title }}</span><span class="pill {{ $issue->status === 'closed' ? 'gr' : ($issue->status === 'resolved' ? 'ok' : 'blue') }}">{{ \App\Domain\Crm\CrmIssueStatus::label($issue->status) }}</span></span>
                <span class="sm mute">{{ ucfirst($issue->category) }} · {{ $issue->created_at->format('d M Y') }}</span>
            </a>
        @empty
            <p class="mute" style="padding:16px 0">No issues involve you yet.</p>
        @endforelse
        <div style="margin-top:16px">{{ $issues->links() }}</div>
    </div>
</x-app-shell>
