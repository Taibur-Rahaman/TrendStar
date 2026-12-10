<x-app-shell title="My Creators" active="Dashboard">
    <div class="hd">
        <div>
            <div class="lbl">Trusted creators, first</div>
            <h1 style="margin-top:4px">My Creators</h1>
        </div>
    </div>

    <div class="glass panel" style="max-width:760px;margin:0 auto">
        <h3>Creators you have worked with</h3>
        @forelse ($pairs as $pair)
            <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line);margin-top:10px">
                <div>
                    <span class="b">{{ $pair->creator->creatorProfile?->display_name ?? $pair->creator->name }}</span>
                    <span class="pill {{ $pair->isTrusted() ? 'gr' : 'or' }}" style="margin-left:8px">{{ $pair->isTrusted() ? 'Trusted' : $pair->successful_deals.' deal'.($pair->successful_deals === 1 ? '' : 's').' together' }}</span>
                    <div class="s" style="margin-top:4px">Trusted after 2 successful deals together. Rebook clones the last brief in one tap.</div>
                </div>
                <form method="post" action="{{ route('my-creators.rebook', $pair) }}">@csrf
                    <button class="btn or" type="submit">Rebook</button>
                </form>
            </div>
        @empty
            <div class="empty" style="margin-top:14px">No creators yet. Complete deals and your creators will show up here.</div>
        @endforelse
    </div>
    @if ($pairs->isEmpty())
        <div class="sm mute" style="max-width:760px;margin:16px auto 0;line-height:1.6">
            Trusted after 2 successful deals together. Rebook clones the last brief in one tap.
            <a class="lnk" href="{{ route('creators.index') }}">Browse creators</a> to start your first deal.
        </div>
    @endif
</x-app-shell>
