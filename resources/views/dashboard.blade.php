<x-app-shell title="Dashboard">
    @php $isBrand = $mode === \App\Enums\Mode::Brand; @endphp
    <div class="hd">
        <div>
            <div class="lbl">{{ now()->setTimezone(config('trendstar.business_timezone'))->format('l, F j') }}</div>
            <h1 style="margin-top:4px">Hi, {{ \Illuminate\Support\Str::of($user->name)->before(' ') }}</h1>
        </div>
        @if ($isBrand)
            <a class="btn gh" href="{{ route('creators.index') }}"><x-icon name="search" :size="16" />Find creators</a>
        @else
            <a class="btn or" href="{{ route('campaigns.index') }}"><x-icon name="compass" :size="16" />Find campaigns</a>
        @endif
    </div>

    {{-- Dashboard UI redesign: "Right now" status rows + quick actions. --}}
    <div class="dash-grid">
        <section class="glass panel dash-card">
            <div class="sec-title"><h3>Right now</h3><span class="xs mute">Live numbers, updated when you load the page</span></div>
            <div class="rn-list">
                @foreach ($rightNow as $row)
                    <a class="rn-row" href="{{ $row['href'] }}">
                        <span class="rn-ic {{ $row['tint'] }}"><x-icon :name="$row['icon']" :size="20" /></span>
                        <span class="f1"><span class="b" style="display:block">{{ $row['label'] }}</span><span class="xs mute">{{ $row['sub'] }}</span></span>
                        <span class="v num">{{ $row['value'] }}</span>
                        <x-icon name="chevron-right" :size="16" class="chev" />
                    </a>
                @endforeach
            </div>
        </section>
        <section class="glass panel dash-card">
            <div class="sec-title"><h3>Quick actions</h3></div>
            <div class="qa-grid">
                @if ($isBrand)
                    <a class="qa-tile" href="{{ route('campaigns.create') }}"><span class="rn-ic orange"><x-icon name="plus" :size="18" /></span>Post campaign</a>
                    <a class="qa-tile" href="{{ route('clipping.campaigns.create') }}"><span class="rn-ic orange"><x-icon name="video" :size="18" /></span>Clipping campaign</a>
                    <a class="qa-tile" href="{{ route('creators.index') }}"><span class="rn-ic blue"><x-icon name="search" :size="18" /></span>Find creators</a>
                @else
                    <a class="qa-tile" href="{{ route('campaigns.index') }}"><span class="rn-ic orange"><x-icon name="compass" :size="18" /></span>Find campaigns</a>
                    <a class="qa-tile" href="{{ route('creator.profile.edit') }}"><span class="rn-ic blue"><x-icon name="user" :size="18" /></span>My profile</a>
                @endif
                <a class="qa-tile" href="{{ route('messages.index') }}"><span class="rn-ic green"><x-icon name="message-square" :size="18" /></span>Messages</a>
                <a class="qa-tile" href="{{ route('wallet.index') }}"><span class="rn-ic amber"><x-icon name="wallet" :size="18" /></span>Wallet</a>
                <a class="qa-tile" href="{{ route('invite.index') }}"><span class="rn-ic orange"><x-icon name="gift" :size="18" /></span>Invite &amp; Earn</a>
                <a class="qa-tile" href="{{ route('home') }}"><span class="rn-ic blue"><x-icon name="eye" :size="18" /></span>Marketplace</a>
            </div>
        </section>
    </div>

    {{-- Dashboard UI redesign: wallet card. No top-up flow exists in the
         app, so there is no "Add fund" button — the balance links to the
         wallet page, where the same totals are broken down. --}}
    <section class="glass panel dash-card" style="margin-bottom:16px">
        <div class="sec-title"><h3>Wallet</h3><a class="btn gh sm" href="{{ route('wallet.index') }}">View wallet</a></div>
        <div class="wallet-strip">
            <div class="ws"><div class="lbl">Ready to pay out</div><div class="v num">{{ \App\Support\Money::format($walletTotals['ready']) }}</div></div>
            <div class="ws"><div class="lbl">In {{ config('trendstar.payout_hold_days') }}-day hold</div><div class="v num">{{ \App\Support\Money::format($walletTotals['in_hold']) }}</div></div>
            <div class="ws"><div class="lbl">Paid out</div><div class="v num">{{ \App\Support\Money::format($walletTotals['paid']) }}</div></div>
            <div class="ws"><div class="lbl">Held in escrow (as brand)</div><div class="v num">{{ \App\Support\Money::format($walletTotals['escrow_held']) }}</div></div>
        </div>
    </section>

    {{-- Brief 6: profile card --}}
    <div class="glass panel row gap16" id="profile-card" style="margin-bottom:16px;flex-wrap:wrap">
        @if ($isBrand)
            <div class="kic" style="background:var(--or-t);color:var(--or);width:40px;height:40px;border-radius:12px;display:grid;place-items:center"><x-icon name="briefcase" :size="18" /></div>
            <div class="f1">
                <div class="b">{{ $brandProfile ? $brandProfile->company_name : 'Set up your brand profile' }}</div>
                <div class="xs mute">{{ $brandProfile ? 'Company details, logo, contact and billing.' : 'Add your company name, logo, contact and billing details before you hire.' }}</div>
            </div>
            <a class="btn {{ $brandProfile ? 'gh' : 'or' }}" href="{{ route('brand.profile.edit') }}"><x-icon :name="$brandProfile ? 'pencil' : 'plus'" :size="16" />{{ $brandProfile ? 'Edit brand profile' : 'Create brand profile' }}</a>
        @else
            <div class="kic" style="background:var(--or-t);color:var(--or);width:40px;height:40px;border-radius:12px;display:grid;place-items:center"><x-icon name="user" :size="18" /></div>
            <div class="f1">
                <div class="b">{{ $creatorProfile ? $creatorProfile->display_name : 'Create your creator profile' }}</div>
                <div class="xs mute">{{ $creatorProfile ? 'Rate card, custom services, portfolio and availability.' : 'Brands can only find and hire you once your profile exists.' }}</div>
            </div>
            @if ($creatorProfile)
                <a class="btn gh" href="{{ route('creators.show', $creatorProfile) }}"><x-icon name="eye" :size="16" />View public profile</a>
            @endif
            <a class="btn {{ $creatorProfile ? 'gh' : 'or' }}" href="{{ route('creator.profile.edit') }}"><x-icon :name="$creatorProfile ? 'pencil' : 'plus'" :size="16" />{{ $creatorProfile ? 'Edit profile' : 'Create profile' }}</a>
        @endif
    </div>

    <div class="k3">
        @if ($isBrand)
            <div class="glass kpi"><span class="lbl">Platform fee for brands</span><div class="v">{{ config('trendstar.brand_fee_percent') }}%</div><div class="s">You pay the creator's rate, nothing extra</div></div>
            <div class="glass kpi"><span class="lbl">Your campaigns</span><div class="v">{{ $myCampaigns->count() }}</div><div class="s">Post a campaign to start hiring creators</div></div>
            <div class="glass kpi"><span class="lbl">Draft review window</span><div class="v">{{ config('trendstar.draft_review_hours') }}h</div><div class="s">Unflagged drafts auto-approve after {{ config('trendstar.draft_auto_approve_hours') }}h</div></div>
        @else
            <div class="glass kpi"><span class="lbl">Applications sent</span><div class="v">{{ $myApplications->count() }}</div><div class="s">Latest five shown below</div></div>
            <div class="glass kpi"><span class="lbl">TrendStar fee</span><div class="v">{{ config('trendstar.creator_commission_percent') }}%</div><div class="s">{{ config('trendstar.monthly_cashback_percent') }}% back from your 2nd deal each month</div></div>
            <div class="glass kpi"><span class="lbl">Payout hold</span><div class="v">{{ config('trendstar.payout_hold_days') }} days</div><div class="s">Starts when the brand approves</div></div>
        @endif
    </div>

    {{-- Brief 8c: the invite area, reachable from both dashboards --}}
    <div class="glass panel row gap16" id="invite-card" style="margin-top:16px;flex-wrap:wrap">
        <x-icon name="gift" />
        <div style="flex:1;min-width:200px">
            <div class="b">Invite & Earn</div>
            <div class="xs mute">Bring a brand to TrendStar with your link and earn on its completed deals.</div>
        </div>
        <a class="btn gh" href="{{ route('invite.index') }}"><x-icon name="arrow-right" :size="16" />Open Invite & Earn</a>
    </div>

    <div class="glass panel" id="my-deals" style="margin-top:16px">
        <h3>Your deals</h3>
        @forelse ($myDeals as $deal)
            <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line);margin-top:10px">
                <a class="b" href="{{ route('deals.show', $deal) }}">{{ $deal->title }} ({{ $deal->reference }})</a>
                <span class="pill or">{{ ucfirst(str_replace('_', ' ', $deal->status)) }}@if ($deal->payout_release_at) · {{ $deal->holdDaysRemaining() }} days left @endif</span>
            </div>
        @empty
            <div class="empty" style="margin-top:14px">No deals yet.</div>
        @endforelse
    </div>

    <div class="glass panel" id="{{ $isBrand ? 'my-campaigns' : 'my-applications' }}" style="margin-top:16px">
        @if ($isBrand)
            <h3>Your campaigns</h3>
            @forelse ($myCampaigns as $c)
                <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line);margin-top:10px"><a class="b" href="{{ route('campaigns.show', $c) }}">{{ $c->title }}</a><span class="pill gr">{{ ucfirst($c->status) }}</span></div>
            @empty
                <div class="empty" style="margin-top:14px">No campaigns yet. <a href="{{ route('campaigns.create') }}" style="color:var(--or-d);font-weight:550">Post your first campaign</a> to start working with creators.</div>
            @endforelse
        @else
            <h3>Your applications</h3>
            @forelse ($myApplications as $a)
                <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line);margin-top:10px"><a class="b" href="{{ route('campaigns.show', $a->campaign) }}">{{ $a->campaign->title }}</a><span class="pill or">{{ ucfirst($a->status) }}</span></div>
            @empty
                <div class="empty" style="margin-top:14px">You haven't applied to anything yet. <a href="{{ route('campaigns.index') }}" style="color:var(--or-d);font-weight:550">Browse live campaigns</a></div>
            @endforelse
        @endif
    </div>
</x-app-shell>
