<x-app-shell title="My notes">
    <div class="hd">
        <div>
            <div class="lbl">Notes</div>
            <h1 style="margin-top:4px">Brands you brought in</h1>
        </div>
        <a class="btn or" href="{{ route('referral.claims.create') }}">Add a note</a>
    </div>

    <div class="glass panel">
        @forelse ($claims as $claim)
            <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line)">
                <div>
                    <div class="b">{{ $claim->brandProfile?->company_name ?? '—' }}</div>
                    <div class="xs mute">{{ $claim->created_at?->format('j M Y') }} · {{ $claim->claimant_name }}</div>
                </div>
                <span class="pill">{{ $claim->status }}</span>
            </div>
        @empty
            <p class="mute">Nothing here yet. If you brought a brand to TrendStar, add a note and the team will check it.</p>
        @endforelse

        {{ $claims->links() }}
    </div>
</x-app-shell>
