<x-app-shell title="Challenge">
    <div class="hd">
        <div>
            <div class="lbl">Challenge Campaign — {{ $pool->hashtag }}</div>
            <h1 style="margin-top:4px">{{ $pool->theme }}</h1>
            <div class="s">Entries close {{ $pool->entry_deadline->format('l, F j, Y g:i A') }} — views count for 30 days from each submission.</div>
        </div>
        <span class="pill {{ $pool->status === 'judged' ? 'gr' : 'or' }}">{{ ucfirst($pool->status) }}</span>
    </div>

    <div class="k3">
        <div class="glass kpi"><span class="lbl">Pool (escrowed)</span><div class="v">{{ number_format($pool->pool_amount_minor / 100, 2) }} {{ $pool->currency }}</div><div class="s">Top 3: {{ implode(' / ', $pool->prizeSplit()) }}%</div></div>
        <div class="glass kpi"><span class="lbl">Participation pay</span><div class="v">{{ number_format($pool->participation_pay_minor / 100, 2) }} {{ $pool->currency }}</div><div class="s">Per participant, from the remainder</div></div>
        <div class="glass kpi"><span class="lbl">Entries</span><div class="v">{{ $pool->entries->count() }} / {{ $pool->participant_limit }}</div><div class="s">One video per creator</div></div>
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>Entries</h3>
        @forelse ($pool->entries->sortBy('rank') as $entry)
            <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line)">
                <div>
                    <span class="b">{{ $entry->rank ? '#'.$entry->rank.' — ' : '' }}{{ $entry->creator->name }}</span>
                    <div class="s">{{ $entry->video_url }} — submitted {{ $entry->submitted_at->format('M j, Y') }}</div>
                </div>
                <span class="pill gr">{{ number_format($entry->counted_views) }} counted views</span>
            </div>
        @empty
            <div class="empty" style="margin-top:14px">No entries yet.</div>
        @endforelse

        @if ($pool->status === 'escrowed')
            <form method="post" action="{{ route('challenges.entries.store', $pool) }}" style="display:flex;gap:10px;margin-top:14px">
                @csrf
                <input type="url" name="video_url" placeholder="Your video link" required maxlength="500" style="flex:1">
                <button class="btn or" type="submit">Submit entry</button>
            </form>
        @endif
    </div>

    @if ($pool->prizes->isNotEmpty())
        <div class="glass panel" style="margin-top:16px">
            <h3>Payouts</h3>
            @foreach ($pool->prizes as $prize)
                <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line)">
                    <span>{{ ucfirst($prize->kind) }}{{ $prize->rank ? ' — rank '.$prize->rank : '' }} — {{ $prize->creator->name }}</span>
                    <span class="b">{{ number_format($prize->gross_minor / 100, 2) }} {{ $prize->currency }}</span>
                </div>
            @endforeach
            <div class="s" style="margin-top:8px">Each payout is a deal with the 30% cut and a 7-day hold. Ranking is by counted views; there is no manual override.</div>
        </div>
    @endif

    @if ($pool->status === 'escrowed')
        @auth('admin')
        <form method="post" action="{{ route('challenges.judge', $pool) }}" style="margin-top:16px">
            @csrf
            <button class="btn or" type="submit">Judge challenge</button>
        </form>
        @endauth
    @endif
</x-app-shell>
