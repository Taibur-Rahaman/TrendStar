<x-admin-page title="Challenges" label="Admin · Challenge campaigns">
    <div class="glass panel" style="margin-top:16px">
        <p class="sm">
            <strong>{{ $counts['total'] }} challenge pools</strong> ·
            {{ $counts['escrowed'] }} escrowed ·
            <strong>{{ $counts['awaiting'] }} awaiting judging</strong> ·
            {{ $counts['judged'] }} judged
        </p>
        <p class="sm mute" style="margin-top:6px">
            “Awaiting judging” means the pool is escrowed and its entry deadline has passed.
            Judging itself happens on the challenge page — open a pool below and use the
            existing admin-only Judge button there. This page is read-only.
        </p>
        <nav class="tabs" style="margin-top:14px;flex-wrap:wrap" aria-label="Challenge filter">
            <a href="{{ route('admin.challenges.index') }}" style="text-decoration:none"><span class="{{ $filter === 'all' ? 'on' : '' }}">All pools</span></a>
            <a href="{{ route('admin.challenges.index', ['filter' => 'awaiting']) }}" style="text-decoration:none"><span class="{{ $filter === 'awaiting' ? 'on' : '' }}">Awaiting judging ({{ $counts['awaiting'] }})</span></a>
        </nav>
        <table style="margin-top:14px">
            <thead><tr><th>Challenge</th><th>Brand</th><th>Status</th><th>Pool</th><th>Participation pay</th><th>Entry deadline</th><th>Entries</th><th>Prizes</th><th></th></tr></thead>
            <tbody>
            @forelse ($pools as $pool)
                @php
                    $awaiting = $pool->status === 'escrowed' && $pool->entry_deadline && $pool->entry_deadline->isPast();
                @endphp
                <tr>
                    <td class="sm"><strong>{{ $pool->hashtag ?? '—' }}</strong>@if ($pool->theme)<br><span class="mute">{{ $pool->theme }}</span>@endif</td>
                    <td class="sm">{{ $pool->brand?->name ?? '—' }}@if ($pool->brand?->email)<br><span class="mute">{{ $pool->brand->email }}</span>@endif</td>
                    <td class="sm">
                        @if ($awaiting)
                            <strong>Awaiting judging</strong>
                        @elseif ($pool->status === 'escrowed')
                            Escrowed — entries open
                        @else
                            {{ ucfirst($pool->status) }}
                        @endif
                    </td>
                    <td class="sm">{{ number_format($pool->pool_amount_minor / 100, 2) }} {{ $pool->currency }}</td>
                    <td class="sm">{{ $pool->participation_pay_minor !== null ? number_format($pool->participation_pay_minor / 100, 2).' '.$pool->currency : '—' }}</td>
                    <td class="sm">{{ $pool->entry_deadline?->format('d M Y H:i') ?? '—' }}</td>
                    <td class="sm">{{ $pool->entries_count }}</td>
                    <td class="sm">{{ $pool->prizes_count }}</td>
                    <td class="sm"><a href="{{ route('challenges.show', $pool) }}">Open challenge</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="mute">{{ $filter === 'awaiting' ? 'No challenge pools are awaiting judging.' : 'No challenge pools have been created yet.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:16px">{{ $pools->links() }}</div>
    </div>
</x-admin-page>
