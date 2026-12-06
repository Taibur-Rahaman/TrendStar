<x-app-shell title="Disputes" active="Disputes">
    <div class="hd"><div><div class="lbl">Brand</div><h1 style="margin-top:4px">Disputes</h1></div>
    <a class="btn or" href="{{ route('brand.disputes.create') }}"><x-icon name="plus" :size="16" />Open a dispute</a></div>
    <p class="mute sm" style="margin-top:8px">Disputes can only be opened inside the 7-day hold after a deal is approved.</p>
    <div class="glass panel" style="margin-top:16px">
        @forelse ($disputes as $dispute)
            <a href="{{ route('brand.disputes.show', $dispute) }}" style="display:block;text-decoration:none;color:inherit;padding:14px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ $dispute->deal->reference ?? 'Deal' }} — {{ ucfirst(str_replace('_', ' ', $dispute->reason)) }}</span><span class="pill {{ $dispute->isResolved() ? 'ok' : 'warn' }}">{{ ucfirst(str_replace('_', ' ', $dispute->status)) }}</span></span>
                <span class="sm mute">{{ $dispute->created_at->format('d M Y') }}</span>
            </a>
        @empty
            <p class="mute" style="padding:16px 0">No disputes yet.</p>
        @endforelse
        <div style="margin-top:16px">{{ $disputes->links() }}</div>
    </div>
</x-app-shell>
