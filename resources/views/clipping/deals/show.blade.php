<x-layouts.base :title="'Clipping deal ' . $deal->reference">
<x-guest-topbar />
<x-flash />
<div class="wrap" style="max-width:900px;padding-top:28px;padding-bottom:48px">
    <div class="glass panel" style="padding:28px">
        <div class="xs mute">{{ $deal->reference }} · Clipping · {{ ucfirst(str_replace('_', ' ', $deal->status)) }}</div>
        <h1 style="font-size:26px;margin:10px 0">{{ $deal->title }}</h1>
        <div class="kv">
            <div><div class="lbl">Brand</div><div class="v">{{ $deal->brand->name }}</div></div>
            <div><div class="lbl">Creator</div><div class="v">{{ $deal->creator->name }}</div></div>
            <div><div class="lbl">Rate per 1,000 views</div><div class="v">{{ \App\Support\Money::format((int) $clipping->rate_per_1000_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Escrow budget</div><div class="v">{{ \App\Support\Money::format((int) $clipping->budget_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Views counted</div><div class="v">{{ number_format((int) $clipping->views_counted) }}</div></div>
            <div><div class="lbl">Earned</div><div class="v">{{ \App\Support\Money::format((int) $clipping->earned_amount_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Window</div><div class="v">@if ($clipping->posted_at){{ $clipping->posted_at->format('M j, Y') }} – {{ $clipping->view_window_end?->format('M j, Y') }}@else Not started @endif</div></div>
            <div><div class="lbl">Payout release</div><div class="v">{{ $deal->payout_release_at?->format('M j, Y') ?? 'After the 30-day window ends' }}</div></div>
        </div>
        @if ($clipping->fake_view_flagged)<div class="lockbox" style="margin-top:16px"><x-icon name="circle-alert" :size="16" />This deal is flagged for fake views. Finalize and payout are blocked until an admin clears the flag.</div>@endif
        @if ($clipping->video_deleted_at)<div class="lockbox" style="margin-top:16px"><x-icon name="circle-alert" :size="16" />The video was deleted on {{ $clipping->video_deleted_at->format('M j, Y') }}. View counting stopped at deletion.</div>@endif
        @if ($clipping->post_url)<p style="margin-top:14px"><a href="{{ $clipping->post_url }}" target="_blank" rel="noopener">View the published post</a></p>@endif
    </div>

    @auth
        @if ((int) $deal->brand_user_id === (int) auth()->id() && $deal->status === 'awaiting_escrow')
            <div class="glass panel" style="margin-top:16px;padding:24px">
                <h3>Fund escrow</h3>
                <p class="mute">Fund the {{ \App\Support\Money::format((int) $clipping->budget_minor, $deal->currency) }} budget so the creator can post the video.</p>
                @error('fund')<div class="ferr">{{ $message }}</div>@enderror
                <form method="post" action="{{ route('clipping.deals.fund', $deal) }}">@csrf<button class="btn or" type="submit">Fund escrow</button></form>
            </div>
        @endif
        @if ((int) $deal->creator_user_id === (int) auth()->id() && $deal->status === 'funded')
            <div class="glass panel" style="margin-top:16px;padding:24px">
                <h3>Submit your post link</h3>
                <p class="mute">Post the video on your own page, then paste the link here. The 30-day view window starts at once.</p>
                @error('post_url')<div class="ferr">{{ $message }}</div>@enderror
                <form method="post" action="{{ route('clipping.deals.post-link', $deal) }}">@csrf
                    <div class="fld"><label for="post_url">Post link</label>
                        <input class="inp" id="post_url" name="post_url" type="url" maxlength="500" value="{{ old('post_url') }}" required></div>
                    <button class="btn or" type="submit">Submit post link</button>
                </form>
            </div>
        @endif
        @if ((int) $deal->brand_user_id === (int) auth()->id() && $clipping->isPosted())
            <div class="glass panel" style="margin-top:16px;padding:24px">
                <h3>Record a view snapshot</h3>
                <p class="mute">Views are counted from the latest snapshot inside the 30-day window. Snapshots after the window ends are kept but never counted.</p>
                @error('views_total')<div class="ferr">{{ $message }}</div>@enderror
                <form method="post" action="{{ route('clipping.snapshots.store', $clipping) }}">@csrf
                    <div class="fld"><label for="views_total">Total views</label>
                        <input class="inp" id="views_total" name="views_total" type="number" min="0" step="1" required></div>
                    <div class="fld"><label for="source">Source</label>
                        <select class="inp" id="source" name="source"><option value="api">API</option><option value="manual">Manual</option></select></div>
                    <button class="btn or" type="submit">Record snapshot</button>
                </form>
            </div>
        @endif
    @endauth

    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>View snapshots</h3>
        @forelse ($clipping->snapshots->sortByDesc('read_at') as $snapshot)
            <div class="row gap10" style="justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--line)">
                <span>{{ number_format((int) $snapshot->views_total) }} views · {{ $snapshot->source }}</span>
                <span class="xs mute">{{ $snapshot->read_at->format('M j, Y H:i') }}</span>
            </div>
        @empty
            <p class="mute">No snapshots yet.</p>
        @endforelse
    </div>
</div>
</x-layouts.base>
