<x-app-shell title="Connected social accounts">
    <div class="hd">
        <div>
            <div class="lbl">{{ $isBrand ? 'Brand profile' : 'Creator profile' }}</div>
            <h1 style="margin-top:4px">Connected social accounts</h1>
            <p style="color:var(--muted);margin-top:6px">Connecting is optional and read-only. TrendStar only reads follower and view totals; it never posts on your behalf. Instagram needs a business account. Numbers lag behind the platforms: Instagram about 48 hours, YouTube about 72 hours.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="glass panel" style="margin-top:12px">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="glass panel" style="margin-top:12px">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="k3" style="margin-top:16px">
        <div class="glass kpi"><span class="lbl">Total views, last 30 days</span><div class="v">{{ number_format($totalViews) }}</div><div class="s">Across all connected accounts</div></div>
        @if ($isBrand)
            <div class="glass kpi"><span class="lbl">Live campaigns</span><div class="v">{{ $liveCampaigns }}</div><div class="s">Open for applications</div></div>
        @else
            <div class="glass kpi"><span class="lbl">TrendScore</span><div class="v">{{ $trendScore }}</div><div class="s">Out of 100. Under 3 completed deals it is provisional.</div></div>
        @endif
        <div class="glass kpi"><span class="lbl">Connected accounts</span><div class="v">{{ $accounts->where('status', 'connected')->count() }}</div><div class="s">Tokens expire after 60 days</div></div>
    </div>

    @if ($expiring->isNotEmpty())
        <div class="glass panel" style="margin-top:16px">
            <h3>Reconnect soon</h3>
            @foreach ($expiring as $account)
                <div style="margin-top:8px">{{ $account->platform->label() }} token expires {{ $account->token_expires_at?->toDateString() }}. Reconnect it to keep snapshots running.</div>
            @endforeach
        </div>
    @endif

    @if ($needsReconnect->isNotEmpty())
        <div class="glass panel" style="margin-top:16px">
            <h3>Reconnect your Page</h3>
            @foreach ($needsReconnect as $account)
                <div style="margin-top:8px">
                    {{ $account->platform->label() }}@if ($account->page_name) ({{ $account->page_name }})@endif connection expired, so automatic view fetching has stopped. Reconnect it to keep snapshots running.
                    <a class="btn or" href="{{ route('social-accounts.connect', ['platform' => $account->platform->value]) }}" style="margin-left:8px">Reconnect {{ $account->platform->label() }}</a>
                </div>
            @endforeach
        </div>
    @endif

    @if ($graph->isNotEmpty())
        <div class="glass panel" style="margin-top:16px">
            <h3>Views, last 14 days</h3>
            <div style="display:flex;align-items:flex-end;gap:6px;height:120px;margin-top:12px">
                @php $max = max(1, $graph->max()); @endphp
                @foreach ($graph as $date => $views)
                    <div title="{{ $date }}: {{ number_format($views) }} views" style="flex:1;background:var(--or);border-radius:4px 4px 0 0;height:{{ max(4, round($views / $max * 110)) }}px"></div>
                @endforeach
            </div>
            <div class="s" style="margin-top:8px">Daily totals across all connected accounts.</div>
        </div>
    @endif

    <div class="plat-grid" style="margin-top:16px">
        @foreach ($platforms as $platform)
            @php $account = $accounts->firstWhere('platform', $platform); $snapshot = $account?->latestSnapshot(); @endphp
            <div class="glass panel">
                <div class="row sb">
                    <h3>{{ $platform->label() }}</h3>
                    <div style="display:flex;gap:8px;align-items:center">
                        @if ($account && $account->status === 'connected')
                            <span class="pill gr">Connected</span>
                        @elseif ($account)
                            <span class="pill">{{ ucfirst($account->status) }}</span>
                        @else
                            <span class="pill">Not connected</span>
                        @endif
                        @if (! $account || $account->status !== 'connected')
                            <a class="btn or" href="{{ route('social-accounts.connect', ['platform' => $platform->value]) }}">Connect {{ $platform->label() }}</a>
                        @else
                            <form method="POST" action="{{ route('social-accounts.disconnect', $account) }}" style="margin:0">
                                @csrf
                                <button class="btn gh" type="submit">Disconnect {{ $platform->label() }}</button>
                            </form>
                        @endif
                    </div>
                </div>
                @if ($platform->requiresBusinessAccount())
                    <div class="s" style="margin-top:6px">Needs a Business or Creator account on Instagram. Personal accounts cannot be read.</div>
                @endif
                @if ($account?->page_name)
                    <div class="s" style="margin-top:6px">Page: {{ $account->page_name }}</div>
                @endif
                @if ($account?->metadata['instagram_username'] ?? null)
                    <div class="s" style="margin-top:6px">Instagram: {{ $account->metadata['instagram_username'] }}</div>
                @endif
                <div class="s" style="margin-top:6px">Data lag: about {{ $platform->dataLagHours() }} hours.</div>
                @if ($snapshot)
                    <div class="k4" style="margin-top:12px">
                        <div class="glass kpi"><span class="lbl">Followers</span><div class="v">{{ number_format($snapshot->followers) }}</div></div>
                        <div class="glass kpi"><span class="lbl">Views, last 30 days</span><div class="v">{{ number_format($snapshot->views_prev_30d) }}</div></div>
                        <div class="glass kpi"><span class="lbl">Average view</span><div class="v">{{ number_format($snapshot->avg_view) }}</div></div>
                        <div class="glass kpi"><span class="lbl">Engagement</span><div class="v">{{ number_format((float) $snapshot->engagement_rate, 2) }}%</div></div>
                    </div>
                    @if ($snapshot->change_vs_prev_30d_percent !== null)
                        <div class="s" style="margin-top:8px">Change vs previous 30 days: {{ number_format((float) $snapshot->change_vs_prev_30d_percent, 2) }}%</div>
                    @endif
                    <div class="s" style="margin-top:4px">Last snapshot: {{ $snapshot->snapshot_date->toDateString() }}</div>
                @elseif ($account)
                    <div class="empty" style="margin-top:12px">No snapshot yet. Snapshots run nightly at 02:00 Asia/Dhaka.</div>
                @endif
            </div>
        @endforeach
    </div>
</x-app-shell>
