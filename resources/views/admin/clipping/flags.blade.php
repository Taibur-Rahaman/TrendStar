<x-admin-page title="Clipping flags" label="Admin · Clipping">
    <div class="glass panel" style="margin-top:16px">
        <div class="row sb" style="flex-wrap:wrap;gap:10px">
            <p class="sm mute">A fake-view flag blocks finalising and payout release, and caps the TrendScore. Marking the video deleted during the hold also blocks release.</p>
            <div class="tabs" style="flex:0 0 auto">
                <a href="{{ route('admin.clipping.flags') }}" style="text-decoration:none"><span class="{{ request('show') !== 'flagged' ? 'on' : '' }}">All</span></a>
                <a href="{{ route('admin.clipping.flags', ['show' => 'flagged']) }}" style="text-decoration:none"><span class="{{ request('show') === 'flagged' ? 'on' : '' }}">Flagged</span></a>
            </div>
        </div>
        <table style="margin-top:10px">
            <thead><tr><th>ID</th><th>Deal</th><th>Campaign</th><th>Views</th><th>Fake views</th><th>Video deleted</th><th>Update</th></tr></thead>
            <tbody>
            @forelse ($deals as $c)
                <tr>
                    <td class="mono">{{ $c->id }}</td>
                    <td class="sm">@if ($c->deal)<a href="{{ route('admin.deals.show', $c->deal) }}">{{ $c->deal->reference }}</a>@else — @endif</td>
                    <td class="sm">{{ $c->campaign?->title ?? '—' }}</td>
                    <td class="mono sm">{{ number_format((int) $c->views_counted) }}</td>
                    <td>{!! $c->fake_view_flagged ? '<span class="pill bad">Flagged</span>' : '<span class="pill gr">No</span>' !!}</td>
                    <td class="sm">{{ $c->video_deleted_at?->format('d M Y H:i') ?? '—' }}</td>
                    <td>
                        <form method="post" action="{{ route('admin.clipping-deals.flag', $c) }}" class="row" style="gap:6px;flex-wrap:wrap">
                            @csrf
                            <input type="hidden" name="return" value="flags">
                            <select class="inp" name="fake_view_flagged" style="width:150px" aria-label="Fake view flag">
                                <option value="0" @selected(! $c->fake_view_flagged)>Not flagged</option>
                                <option value="1" @selected($c->fake_view_flagged)>Fake views</option>
                            </select>
                            <input class="inp" type="datetime-local" name="video_deleted_at" style="width:200px" aria-label="Video deleted at">
                            <button class="btn gh sm" type="submit">Save</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="mute">No clipping deals.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:16px">{{ $deals->links() }}</div>
    </div>
</x-admin-page>
