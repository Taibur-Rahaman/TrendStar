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

    {{-- Brand dashboard refine: the profile banner sits above the stats,
         exactly like the owner's reference — only while the profile is
         missing. Once the profile exists, the compact profile card moves
         into the main column below instead. --}}
    @if ($isBrand ? !$brandProfile : !$creatorProfile)
        <div class="setup-banner">
            <div class="f1">
                <div class="b">{{ $isBrand ? 'Set up your brand profile' : 'Create your creator profile' }}</div>
                <div class="xs mute">{{ $isBrand ? 'Add your company name, logo, contact and billing details before you hire.' : 'Brands can only find and hire you once your profile exists.' }}</div>
            </div>
            <a class="btn or" href="{{ $isBrand ? route('brand.profile.edit') : route('creator.profile.edit') }}"><x-icon name="plus" :size="16" />{{ $isBrand ? 'Create brand profile' : 'Create profile' }}</a>
        </div>
    @endif

    {{-- Brand dashboard refine: the four "Right now" figures as stat
         cards in a row (same real data, same links). The tall rows card
         is gone, so the top of the page is a compact strip instead of a
         card with empty space under it. The strip carries its own
         "Right now" heading (eye-toggle scope fix, 2026-12-13). --}}
    <div class="sec-title"><h3>Right now</h3></div>
    <div class="stat-row">
        @foreach ($rightNow as $row)
            <a class="stat-card glass" href="{{ $row['href'] }}">
                <span class="lbl">{{ $row['label'] }}</span>
                <span class="v num">{{ $row['value'] }}</span>
            </a>
        @endforeach
    </div>

    {{-- Brand dashboard refine: two balanced columns. The main column
         holds the lists, the quick actions and (once it exists) the
         profile card; the right column holds the credit-card wallet, the
         wallet breakdown, the platform rules and Invite & Earn — so
         neither column ends with a big empty gap. --}}
    <div class="dash-cols">
        <div class="dash-main">
            <div class="glass panel" id="my-deals">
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

            <div class="glass panel" id="{{ $isBrand ? 'my-campaigns' : 'my-applications' }}">
                @if ($isBrand)
                    <h3>Your campaigns</h3>
                    <div class="xs mute" style="margin-top:2px">Post a campaign to start hiring creators</div>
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

            <section class="glass panel dash-card">
                <div class="sec-title"><h3>Quick actions</h3></div>
                <div class="qa-grid">
                    @if ($isBrand)
                        <a class="qa-tile" href="{{ route('campaigns.create') }}"><span class="rn-ic orange"><x-icon name="plus" :size="18" /></span> Post campaign</a>
                        <a class="qa-tile" href="{{ route('clipping.campaigns.create') }}"><span class="rn-ic orange"><x-icon name="video" :size="18" /></span> Clipping campaign</a>
                        <a class="qa-tile" href="{{ route('creators.index') }}"><span class="rn-ic blue"><x-icon name="search" :size="18" /></span> Find creators</a>
                    @else
                        <a class="qa-tile" href="{{ route('campaigns.index') }}"><span class="rn-ic orange"><x-icon name="compass" :size="18" /></span> Find campaigns</a>
                        <a class="qa-tile" href="{{ route('creator.profile.edit') }}"><span class="rn-ic blue"><x-icon name="user" :size="18" /></span> My profile</a>
                    @endif
                    <a class="qa-tile" href="{{ route('messages.index') }}"><span class="rn-ic green"><x-icon name="message-square" :size="18" /></span> Messages</a>
                    <a class="qa-tile" href="{{ route('wallet.index') }}"><span class="rn-ic amber"><x-icon name="wallet" :size="18" /></span> Wallet</a>
                    <a class="qa-tile" href="{{ route('invite.index') }}"><span class="rn-ic orange"><x-icon name="gift" :size="18" /></span> Invite &amp; Earn</a>
                    <a class="qa-tile" href="{{ route('home') }}"><span class="rn-ic blue"><x-icon name="eye" :size="18" /></span> Marketplace</a>
                </div>
            </section>

            {{-- Brief 6: profile card — now in the main column, only once
                 the profile exists (while it is missing the banner above
                 carries the same call to action). --}}
            @if ($isBrand ? $brandProfile : $creatorProfile)
                <div class="glass panel row gap16" id="profile-card" style="flex-wrap:wrap">
                    @if ($isBrand)
                        <div class="kic" style="background:var(--or-t);color:var(--or);width:40px;height:40px;border-radius:12px;display:grid;place-items:center"><x-icon name="briefcase" :size="18" /></div>
                        <div class="f1">
                            <div class="b">{{ $brandProfile->company_name }}</div>
                            <div class="xs mute">Company details, logo, contact and billing.</div>
                        </div>
                        <a class="btn gh" href="{{ route('brand.profile.edit') }}"><x-icon name="pencil" :size="16" />Edit brand profile</a>
                    @else
                        <div class="kic" style="background:var(--or-t);color:var(--or);width:40px;height:40px;border-radius:12px;display:grid;place-items:center"><x-icon name="user" :size="18" /></div>
                        <div class="f1">
                            <div class="b">{{ $creatorProfile->display_name }}</div>
                            <div class="xs mute">Rate card, custom services, portfolio and availability.</div>
                        </div>
                        <a class="btn gh" href="{{ route('creators.show', $creatorProfile) }}"><x-icon name="eye" :size="16" />View public profile</a>
                        <a class="btn gh" href="{{ route('creator.profile.edit') }}"><x-icon name="pencil" :size="16" />Edit profile</a>
                    @endif
                </div>
            @endif
        </div>

        <div class="dash-side">
            {{-- Credit-card-style wallet, kept prominent per the owner:
                 black card, mode badge, available balance, escrow. Real
                 wallet totals only; the whole card links to the wallet. --}}
            <a class="wallet-card" href="{{ route('wallet.index') }}">
                <span class="wc-top"><span>TrendStar Wallet</span> <span class="wc-badge">{{ $isBrand ? 'BRAND' : 'CREATOR' }}</span></span>
                {{-- Audit fix, 2026-12-11: the middle band was a
                     left-aligned stack (chip, label, amount), leaving
                     the right ~60% of the black card empty. The chip
                     and the balance now share one flex row — chip left,
                     balance right — so the band spans the card. Same
                     real figures, no new data. --}}
                <span class="wc-mid">
                    <span class="wc-chip" aria-hidden="true"></span>
                    <span class="wc-balance">
                        <span class="wc-lbl">Available balance</span>
                        <span class="wc-amount num" data-bal-amt>{{ \App\Support\Money::format($walletTotals['ready']) }}</span><span class="wc-amount num" data-bal-mask aria-hidden="true">••••••</span>
                    </span>
                </span>
                <span class="wc-foot"><span>{{ $user->name }}</span> <span>Escrow <span data-bal-amt>{{ \App\Support\Money::format($walletTotals['escrow_held']) }}</span><span data-bal-mask aria-hidden="true">••••••</span></span></span>
            </a>

            {{-- Dashboard UI redesign: wallet breakdown. No top-up flow
                 exists in the app, so there is no "Add fund" button — the
                 balance links to the wallet page, where the same totals
                 are broken down. --}}
            <section class="glass panel dash-card">
                <div class="sec-title"><h3>Wallet</h3><a class="btn gh sm" href="{{ route('wallet.index') }}">View wallet</a></div>
                <div class="wc-rows">
                    <div class="wc-row"><span>Ready to pay out</span> <span class="num" data-bal-amt>{{ \App\Support\Money::format($walletTotals['ready']) }}</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>
                    <div class="wc-row"><span>In {{ config('trendstar.payout_hold_days') }}-day hold</span> <span class="num" data-bal-amt>{{ \App\Support\Money::format($walletTotals['in_hold']) }}</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>
                    <div class="wc-row"><span>Paid out</span> <span class="num" data-bal-amt>{{ \App\Support\Money::format($walletTotals['paid']) }}</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>
                    <div class="wc-row"><span>Held in escrow</span> <span class="num" data-bal-amt>{{ \App\Support\Money::format($walletTotals['escrow_held']) }}</span><span class="num" data-bal-mask aria-hidden="true">••••••</span></div>
                </div>
            </section>

            {{-- The old KPI row, folded into the right column: the same
                 platform figures, no duplication with the stat cards.
                 It carries its "Platform rules" heading (audit fix,
                 2026-12-11: the section rendered headingless on both
                 dashboards — the string did not exist anywhere in the
                 code). Values are read from config, unchanged. --}}
            <section class="glass panel dash-card">
                <div class="sec-title"><h3>Platform rules</h3></div>
                @if ($isBrand)
                    <div class="wc-rows">
                        <div class="wc-row"><span>Platform fee for brands</span> <span class="num">{{ config('trendstar.brand_fee_percent') }}%</span></div>
                        <div class="wc-row"><span>Draft review window</span> <span class="num">{{ config('trendstar.draft_review_hours') }}h</span></div>
                    </div>
                    <div class="xs mute" style="margin-top:10px">Unflagged drafts auto-approve after {{ config('trendstar.draft_auto_approve_hours') }}h.</div>
                @else
                    <div class="wc-rows">
                        <div class="wc-row"><span>TrendStar fee</span> <span class="num">{{ config('trendstar.creator_commission_percent') }}%</span></div>
                        <div class="wc-row"><span>Payout hold</span> <span class="num">{{ config('trendstar.payout_hold_days') }} days</span></div>
                    </div>
                    <div class="xs mute" style="margin-top:10px">{{ config('trendstar.monthly_cashback_percent') }}% back from your 2nd deal each month.</div>
                @endif
            </section>

            {{-- Brief 8c: the invite area, reachable from both dashboards --}}
            <div class="glass panel row gap16" id="invite-card" style="flex-wrap:wrap">
                <x-icon name="gift" />
                <div style="flex:1;min-width:200px">
                    <div class="b">Invite &amp; Earn</div>
                    <div class="xs mute">Bring a brand to TrendStar with your link and earn on its completed deals.</div>
                </div>
                <a class="btn gh" href="{{ route('invite.index') }}"><x-icon name="arrow-right" :size="16" />Open Invite &amp; Earn</a>
            </div>
        </div>
    </div>
</x-app-shell>
