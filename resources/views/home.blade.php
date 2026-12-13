<x-layouts.base title="Hire creators by real views">
<x-guest-topbar />

<div class="wrap">
    <nav class="chips" aria-label="Categories">
        <a class="chip {{ request('category') ? '' : 'on' }}" href="{{ route('home') }}">All</a>
        @foreach (config('trendstar.categories') as $key => $label)
            {{-- WS-5C §5.12: keep the typed search text on the chip link, so
                 picking a category after typing a query does not drop it.
                 The href carries a q already in the URL; the script at the
                 foot of this page syncs in text typed but not submitted. --}}
            <a class="chip" data-chip-category="{{ $key }}" href="{{ route('creators.index', array_filter(['category' => $key, 'q' => request('q')])) }}">{{ $label }}</a>
        @endforeach
        <a class="chip" href="{{ route('campaigns.index') }}"><x-icon name="film" :size="14" />Ready UGC</a>
        <a class="chip" href="{{ route('campaigns.index') }}"><x-icon name="eye" :size="14" />Pay per view</a>
        <a class="chip" href="{{ route('campaigns.index') }}"><x-icon name="gift" :size="14" />Gifting</a>
    </nav>

    <x-flash />

    {{-- Hero --}}
    <section class="hero glass">
        <div style="position:relative;z-index:2">
            <span class="pill or" style="height:26px;padding:0 10px"><x-icon name="sparkles" :size="14" />Free for brands · {{ config('trendstar.brand_fee_percent') }}% platform fee</span>
            <h1>Hire creators by<br>real views, <em>not</em><br>follower counts.</h1>
            <p class="lead">Find Facebook, Instagram, TikTok and YouTube creators, fund the deal upfront, review drafts in one place and release payment once you approve.</p>
            <div class="row gap10 hero-cta" style="margin-top:28px">
                <a class="btn or" style="height:44px;padding:0 20px;font-size:14.5px" href="{{ route('creators.index') }}"><x-icon name="search" :size="16" />Find creators</a>
                <a class="btn gh" style="height:44px;padding:0 18px;font-size:14.5px" href="{{ route('register', ['as' => 'brand']) }}"><x-icon name="plus" :size="16" />Post a campaign</a>
            </div>
            <div class="trust">
                <div><x-icon name="shield-check" :size="16" />Escrow on every deal</div>
                <div><x-icon name="badge-check" :size="16" />Verified handles</div>
                <div><x-icon name="timer" :size="16" />{{ config('trendstar.draft_review_hours') }}-hour draft reviews</div>
            </div>
        </div>

        {{-- Illustration of the deal flow. Static example, not live data. --}}
        <div style="position:relative;z-index:2;height:400px" aria-hidden="true">
            <div class="glass deal" style="margin-top:18px;width:368px">
                <div class="row sb"><div><div class="xs mute mono">EXAMPLE DEAL</div><div class="b" style="font-size:15px;margin-top:2px">Winter blend launch Reel</div></div><span class="pill or"><span class="d"></span>In hold</span></div>
                <div class="row gap10" style="margin:16px 0 18px;padding:12px;border-radius:12px;background:rgba(255,255,255,.7);border:1px solid var(--line)">
                    <x-avatar initials="NJ" :seed="0" /><div class="f1"><div class="b sm">Nusrat Jahan</div><div class="xs mute">Instagram · 142K avg views</div></div>
                    <div style="text-align:right"><div class="b num">BDT 25,000</div><div class="xs mute">Brand pays, no fee</div></div>
                </div>
                <div class="step"><div class="c"><x-icon name="check" :size="14" /></div><div><div class="t">Escrow funded</div><div class="m">Before any work starts</div></div></div>
                <div class="step"><div class="c"><x-icon name="check" :size="14" /></div><div><div class="t">Draft approved</div><div class="m">Round 2 of 2</div></div></div>
                <div class="step"><div class="c"><x-icon name="check" :size="14" /></div><div><div class="t">Posted and link submitted</div><div class="m">Views tracked from the post</div></div></div>
                <div class="step"><div class="c p"><x-icon name="clock" :size="14" /></div><div class="f1"><div class="t">Payout releases in 4 days</div><div class="bar" style="margin-top:8px"><i style="width:43%"></i></div></div></div>
            </div>
            <div class="glass float" style="left:0;top:290px;width:186px">
                <div class="lbl">Avg. views, last 10 posts</div>
                <div class="row sb" style="margin-top:6px"><span style="font-size:22px;font-weight:620;letter-spacing:-.03em">142K</span><span class="up sm"><x-icon name="trending-up" :size="14" />12%</span></div>
                <svg viewBox="0 0 180 36" style="width:100%;height:36px;margin-top:6px"><defs><linearGradient id="g" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#F36A1D" stop-opacity=".25"/><stop offset="1" stop-color="#F36A1D" stop-opacity="0"/></linearGradient></defs><path d="M0 28 L20 24 L40 26 L60 18 L80 21 L100 14 L120 16 L140 9 L160 11 L180 4 L180 36 L0 36Z" fill="url(#g)"/><path d="M0 28 L20 24 L40 26 L60 18 L80 21 L100 14 L120 16 L140 9 L160 11 L180 4" fill="none" stroke="#F36A1D" stroke-width="1.8"/></svg>
            </div>
        </div>
    </section>

    {{-- Top creators (Livewire: sort tabs update without a page reload) --}}
    <section style="margin-top:48px">
        <livewire:creator-grid :limit="5" />
    </section>

    {{-- Live campaigns --}}
    <section style="margin-top:52px">
        <div class="h-sec">
            <div class="row gap12"><h2>Live campaigns</h2><span class="pill ok"><span class="d"></span>{{ number_format($openCampaignCount) }} open</span></div>
            <a class="lnk" href="{{ route('campaigns.index') }}">Browse all campaigns <x-icon name="chevron-right" :size="14" /></a>
        </div>
        <div class="grid grid3" style="grid-template-columns:repeat(3,1fr)">
            @forelse ($campaigns as $campaign)
                <x-campaign-card :campaign="$campaign" />
            @empty
                <div class="empty" style="grid-column:1/-1">No open campaigns right now.</div>
            @endforelse
        </div>
    </section>

    {{-- How it works --}}
    <section style="margin-top:52px">
        <div class="h-sec"><h2>How TrendStar works</h2></div>
        @php
            // Brief 6: the "Build your profile" step links to the real flow (register when logged out).
            $profileLink = auth()->check()
                ? [route('creator.profile.edit'), auth()->user()->creatorProfile()->exists() ? 'Edit your profile' : 'Create your profile']
                : [route('register', ['as' => 'creator']), 'Create a free account'];
            $steps = [
                ['user-round-plus', 'Build your profile', 'Add niches, rate card and custom services. Verify your handle with a bio code, no social login needed.'],
                ['megaphone', 'Brands post or invite', 'Brands browse creators or post a campaign with budget, format and deadline.'],
                ['lock', 'Money locks in escrow', 'The brand funds the deal before work starts. Drafts and chat stay on TrendStar.'],
                ['wallet', 'Approve, then get paid', 'After approval the payout holds for '.config('trendstar.payout_hold_days').' days, then goes to bKash, Nagad or bank.'],
            ];
        @endphp
        <div class="how">
            @foreach ($steps as $i => [$icon, $t, $d])
                <div class="card"><div class="n">0{{ $i + 1 }}</div><div class="ic"><x-icon :name="$icon" :size="20" /></div><h3>{{ $t }}</h3><p>{{ $d }}</p>
                    @if ($i === 0)<a class="lnk" id="build-profile-link" href="{{ $profileLink[0] }}" style="display:inline-flex;align-items:center;gap:4px;margin-top:12px;color:var(--or-d);font-weight:550;font-size:13px">{{ $profileLink[1] }} <x-icon name="arrow-right" :size="14" /></a>@endif
                </div>
            @endforeach
        </div>
    </section>

    <div class="cta">
        <div class="glass">
            <span class="pill or">For creators</span>
            <h3 style="margin-top:14px">Set your own price. Get paid on time.</h3>
            <p>Build a rate card, add custom services, and keep every brand conversation and payment in one place.</p>
            <a class="btn dk" href="{{ route('register', ['as' => 'creator']) }}">Join as creator <x-icon name="arrow-right" :size="14" /></a>
        </div>
        <div class="dark">
            <span class="pill" style="background:rgba(255,255,255,.1);color:#fff">For brands</span>
            <h3 style="margin-top:14px">Book creators in minutes. Pay nothing extra.</h3>
            <p>Shortlist by real average views, fund escrow, approve drafts and rebook your best creators in one tap.</p>
            <a class="btn or" href="{{ route('register', ['as' => 'brand']) }}">Hire as brand <x-icon name="arrow-right" :size="14" /></a>
            <div style="position:absolute;right:-60px;top:-60px;width:260px;height:260px;border-radius:50%;background:radial-gradient(circle,rgba(243,106,29,.45),transparent 70%)"></div>
        </div>
    </div>

    <footer class="foot">
        <x-logo />
        <nav><a href="{{ route('creators.index') }}">Creators</a><a href="{{ route('campaigns.index') }}">Campaigns</a><a href="{{ route('ugc.index') }}">Ready UGC</a></nav>
        <span>© {{ date('Y') }} TrendStar</span>
    </footer>
</div>
<script>
    // Category chips must carry the search text currently typed in the top
    // bar, not only a q already in the URL: typed-but-unsubmitted text never
    // reaches the server, so the server-rendered chip href cannot see it.
    // Sync each chip's q from the input as the visitor types (and once on
    // click, for autofill); an empty box removes q, matching the no-search
    // href. No dependencies.
    (() => {
        const input = document.querySelector('.top-search input[name="q"]');
        const chips = document.querySelectorAll('[data-chip-category]');
        if (!input || !chips.length) return;
        const sync = () => {
            const q = input.value.trim();
            chips.forEach((chip) => {
                const url = new URL(chip.href, window.location.origin);
                if (q) {
                    url.searchParams.set('q', q);
                } else {
                    url.searchParams.delete('q');
                }
                chip.href = url.toString();
            });
        };
        input.addEventListener('input', sync);
        chips.forEach((chip) => chip.addEventListener('click', sync));
        sync();
    })();
</script>
</x-layouts.base>
