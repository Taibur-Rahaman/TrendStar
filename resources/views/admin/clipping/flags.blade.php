<x-admin-page title="Clipping flags" label="Admin · Clipping">
    <div class="glass panel" style="margin-top:16px">
        <div class="row sb" style="flex-wrap:wrap;gap:10px">
            <p class="sm mute">A fake-view flag blocks finalising and payout release, and caps the TrendScore. Marking the video deleted during the hold also blocks release.</p>
            <div class="tabs" style="flex:0 0 auto">
                <a href="{{ route('admin.clipping.flags') }}" style="text-decoration:none"><span class="{{ request('show') !== 'flagged' ? 'on' : '' }}">All</span></a>
                <a href="{{ route('admin.clipping.flags', ['show' => 'flagged']) }}" style="text-decoration:none"><span class="{{ request('show') === 'flagged' ? 'on' : '' }}">Flagged</span></a>
            </div>
        </div>

        {{-- E3: nightly clipping automation visibility (read-only).
             Heartbeats come from scheduled_job_heartbeats; per-deal
             fetch/hold-check state below is the stored snapshot/flag
             data only — the hold-check records no per-deal pass time. --}}
        <div style="margin-top:14px">
            <p class="sm"><strong>Nightly automation</strong></p>
            <table style="margin-top:6px">
                <thead><tr><th>Job</th><th>Last success</th><th>Last failure</th></tr></thead>
                <tbody>
                @foreach ($automation as $job => $heartbeat)
                    <tr>
                        <td class="mono sm">{{ $job }}</td>
                        <td class="sm">{{ ($heartbeat['last_success_at'] ?? null)?->format('d M Y H:i') ?? 'Never recorded' }}</td>
                        <td class="sm">{{ ($heartbeat['last_failure_at'] ?? null)?->format('d M Y H:i') ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="sm mute" style="margin-top:6px">View refresh records an API snapshot per posted deal; the hold-check re-verifies finalised videos during the payout hold and only writes the fake-view / video-deleted flags shown below. It stores no per-deal pass time, so “no flag recorded” means no problem has been recorded, not a timestamped pass.</p>
        </div>

        <table style="margin-top:10px">
            <thead><tr><th>ID</th><th>Deal</th><th>Campaign</th><th>Counted views</th><th>Latest reading</th><th>Latest vs counted</th><th>Hold / hold-check</th><th>Fake views</th><th>Video deleted</th><th>Update</th></tr></thead>
            <tbody>
            @forelse ($deals as $c)
                @php
                    $latest = $c->latestSnapshot;
                    $delta = $latest ? (int) $latest->views_total - (int) $c->views_counted : null;
                @endphp
                <tr>
                    <td class="mono">{{ $c->id }}</td>
                    <td class="sm">@if ($c->deal)<a href="{{ route('admin.deals.show', $c->deal) }}">{{ $c->deal->reference }}</a>@else — @endif</td>
                    <td class="sm">{{ $c->campaign?->title ?? '—' }}@if ($c->post_platform)<br><span class="mute">{{ ucfirst((string) $c->post_platform) }}</span>@endif</td>
                    <td class="mono sm">{{ number_format((int) $c->views_counted) }}</td>
                    <td class="sm">
                        @if ($latest)
                            <span class="mono">{{ number_format((int) $latest->views_total) }}</span>
                            <br><span class="mute">{{ $latest->source === 'manual' ? 'Manual' : 'API' }} · {{ $latest->read_at?->format('d M Y H:i') }}</span>
                            @if ($latest->total_video_views !== null)
                                <br><span class="mute">Total video views {{ number_format((int) $latest->total_video_views) }}</span>
                            @endif
                            <br><span class="mute">{{ number_format((int) $c->snapshots_count) }} reading(s)</span>
                        @else
                            <span class="mute">No readings yet</span>
                        @endif
                    </td>
                    <td class="mono sm">
                        @if ($delta === null)
                            —
                        @elseif ($delta < 0)
                            <span class="pill bad">{{ number_format($delta) }}</span>
                        @else
                            +{{ number_format($delta) }}
                        @endif
                    </td>
                    <td class="sm">
                        @if ($c->video_deleted_at)
                            <span class="pill bad">Video deleted</span>
                            @if ($c->deal && $c->isDeletedDuringHold())<br><span class="mute">During hold — release blocked</span>@endif
                        @elseif ($c->fake_view_flagged)
                            <span class="pill bad">Flagged</span><br><span class="mute">Release blocked</span>
                        @elseif ($c->deal?->status === 'in_hold')
                            In hold{{ $c->deal->payout_release_at ? ' until '.$c->deal->payout_release_at->format('d M Y H:i') : '' }}
                            <br><span class="mute">No flag recorded</span>
                        @else
                            {{ $c->deal?->status ?? '—' }}<br><span class="mute">No flag recorded</span>
                        @endif
                    </td>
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
                <tr><td colspan="10" class="mute">No clipping deals.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:16px">{{ $deals->links() }}</div>
    </div>
</x-admin-page>
