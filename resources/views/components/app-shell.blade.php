@props(['title' => null, 'active' => 'Dashboard'])
@php
    $user = auth()->user();
    $mode = $user->active_mode ?? \App\Enums\Mode::Creator;
    $isBrand = $mode === \App\Enums\Mode::Brand;
    // Dashboard UI redesign: nav entries carry a stable key (for
    // favourites) and a group heading. Labels and routes are unchanged.
    $nav = [
        ['dashboard', 'Overview', 'layout-dashboard', 'Dashboard', route('dashboard')],
        ['discover', 'Overview', 'compass', $isBrand ? 'Discover creators' : 'Discover', $isBrand ? route('creators.index') : route('campaigns.index')],
        ['campaigns', 'Overview', 'megaphone', 'Campaigns', route('campaigns.index')],
        ['messages', 'Workspace', 'message-square', 'Messages', route('messages.index')],
        ['wallet', 'Workspace', 'wallet', 'Wallet', route('wallet.index')],
        // Clipping: both lists sit together in the Workspace group — the
        // brand-only campaigns list next to the deals list (both modes).
        ...($isBrand ? [['clipping-campaigns', 'Workspace', 'film', 'Clipping campaigns', route('clipping.campaigns.index')]] : []),
        ['clipping-deals', 'Workspace', 'video', 'Clipping deals', route('clipping.deals.index')],
        $isBrand
            ? ['profile', 'Profile', 'briefcase', 'Brand profile', route('brand.profile.edit')]
            : ['profile', 'Profile', 'user', 'My profile', route('creator.profile.edit')],
        $isBrand
            ? ['support', 'Profile', 'message-square', 'Support', route('brand.crm.index')]
            : ['verification', 'Profile', 'shield-check', 'Verification', route('creator.bio.index')],
        $isBrand
            ? ['disputes', 'Profile', 'shield', 'Disputes', route('brand.disputes.index')]
            : ['support', 'Profile', 'message-square', 'Support', route('creator.crm.index')],
        ['invite', 'Earn', 'gift', 'Invite & Earn', route('invite.index')],
    ];
    // Brief 8c light view: joined through an invite link with no profile
    // and no deal yet, so only the invite area and profile set-up show.
    if ($user->isInviteLight()) {
        $nav = [
            ['invite', 'Earn', 'gift', 'Invite & Earn', route('invite.index')],
            $isBrand
                ? ['profile', 'Profile', 'briefcase', 'Brand profile', route('brand.profile.edit')]
                : ['profile', 'Profile', 'user', 'My profile', route('creator.profile.edit')],
        ];
    }
    // Favourites row: saved keys, in sidebar order, limited to the items
    // in this mode's nav. Defaults come from the user model.
    $favKeys = $user->favouriteNavKeys();
    $favNav = array_values(array_filter($nav, fn ($item) => in_array($item[0], $favKeys, true)));
    // Balance card: real wallet totals only (see User::walletBalanceSummary).
    $bal = $user->walletBalanceSummary();
    $balHeadline = $isBrand ? $bal['escrow_held'] : $bal['ready'];
    $balHeadlineLabel = $isBrand ? 'In escrow' : 'Available';
@endphp
<x-layouts.base :title="$title">
    <header class="top">
        {{-- Brief 7: phone menu button (hidden on desktop by CSS) --}}
        <button type="button" class="icb menu-btn" aria-label="Open menu" aria-controls="app-nav" aria-expanded="false" data-nav-open><x-icon name="menu" /></button>
        <x-logo />
        <form action="{{ $isBrand ? route('creators.index') : route('campaigns.index') }}" method="get" class="search" style="margin-left:24px;max-width:360px" role="search">
            <label class="q"><x-icon name="search" :size="16" /><span class="sr">Search</span>
                <input type="search" name="q" placeholder="{{ $isBrand ? 'Search creators' : 'Search campaigns' }}"></label>
        </form>
        <div style="flex:1"></div>
        <div class="mode" role="group" aria-label="Switch mode">
            <form method="post" action="{{ route('mode.update') }}">@csrf
                <button name="mode" value="creator" class="{{ $isBrand ? '' : 'on' }}" @if(! $isBrand) aria-pressed="true" @endif><x-icon name="video" :size="14" /> Creator</button>
                <button name="mode" value="brand" class="{{ $isBrand ? 'on' : '' }}" @if($isBrand) aria-pressed="true" @endif><x-icon name="briefcase" :size="14" /> Brand</button>
            </form>
        </div>
        @if ($isBrand)
            <span class="pill blue" style="height:24px">Brand mode</span>
            <a class="btn or post-btn" href="{{ route('campaigns.create') }}" aria-label="Post campaign"><x-icon name="plus" :size="16" /> Post campaign</a>
        @else
            <span class="pill or" style="height:24px">Creator mode</span>
        @endif
        {{-- Dashboard UI redesign: balance card (real wallet totals) + language pill.
             The pill links to Settings > Language, where the choice lives today;
             it does not switch the UI language (Bangla strings do not exist yet).
             The balance card is hidden in the invite light view: until a
             profile exists the user has no wallet to open (InviteAreaTest). --}}
        @unless ($user->isInviteLight())
        <div class="bal-card" data-bal>
            <a class="bal-main" href="{{ route('wallet.index') }}" aria-label="Wallet — {{ $balHeadlineLabel }} {{ \App\Support\Money::format($balHeadline) }}">
                <span class="bal-ic"><x-icon name="wallet" :size="16" /></span>
                <span class="bal-tx">
                    <span class="bal-lbl">{{ $balHeadlineLabel }}</span>
                    <span class="bal-amt num">{{ \App\Support\Money::format($balHeadline) }}</span>
                    <span class="bal-mask num" aria-hidden="true">••••••</span>
                </span>
            </a>
            <button type="button" class="bal-eye" data-bal-eye aria-label="Show or hide balance" aria-pressed="false"><span class="ic-eye"><x-icon name="eye" :size="15" /></span><span class="ic-eye-off"><x-icon name="eye-off" :size="15" /></span></button>
        </div>
        @endunless
        <a class="lang-pill" href="{{ route('settings.index') }}#language" title="Language settings — TrendStar is in English for now"><span class="on">EN</span> <span class="lang-sep">/</span> <span>বাংলা</span></a>
        @php $unread = $user->unreadNotifications()->count(); @endphp
        <a class="icb" href="{{ route('messages.index') }}" aria-label="Messages"><x-icon name="message-square" /></a>
        <a class="icb" href="{{ route('settings.index') }}#notifications" aria-label="Notifications{{ $unread ? ' ('.$unread.' unread)' : '' }}"><x-icon name="bell" />@if ($unread)<span class="dot"></span>@endif</a>
        <x-avatar :initials="$user->initials()" :seed="$user->id" />
    </header>
    <div class="shell">
        <nav class="side" id="app-nav" aria-label="Main">
            {{-- Brief 7: drawer header, shown only when the sidebar is a phone drawer --}}
            <div class="side-head"><x-logo /><button type="button" class="icb" aria-label="Close menu" data-nav-close><x-icon name="x" /></button></div>
            {{-- Dashboard UI redesign: profile card + menu search, shown when
                 the rail is expanded (or the phone drawer is open). --}}
            <div class="side-profile">
                <x-avatar :initials="$user->initials()" :seed="$user->id" />
                <span class="side-profile-tx"><span class="b">{{ $user->name }}</span>
                    <span class="xs mute">{{ $isBrand ? 'Brand' : 'Creator' }} mode</span></span>
            </div>
            <div class="nav-search-wrap">
                <x-icon name="search" :size="15" />
                <input type="search" class="nav-search" placeholder="Search the menu…" aria-label="Search the menu" data-nav-search>
            </div>
            @php $group = null; @endphp
            @foreach ($nav as [$key, $grp, $icon, $label, $href])
                @if ($grp !== $group)
                    @php $group = $grp; @endphp
                    <div class="cap nav-cap">{{ $grp }}</div>
                @endif
                <div class="nav-row" data-nav-label="{{ strtolower($label) }}">
                    <a class="nav {{ $label === $active ? 'on' : '' }}" href="{{ $href }}"><x-icon :name="$icon" /> <span class="nav-lbl">{{ $label }}</span></a>
                    <form method="post" action="{{ route('nav-favourites.toggle') }}" class="fav-form">@csrf
                        <input type="hidden" name="key" value="{{ $key }}">
                        <button type="submit" class="fav-star {{ in_array($key, $favKeys, true) ? 'on' : '' }}" aria-label="{{ in_array($key, $favKeys, true) ? 'Remove '.$label.' from favourites' : 'Add '.$label.' to favourites' }}" title="{{ in_array($key, $favKeys, true) ? 'Remove from favourites' : 'Add to favourites' }}"><x-icon name="star" :size="15" /></button>
                    </form>
                </div>
            @endforeach
            <div style="flex:1"></div>
            <a class="nav" href="{{ route('home') }}"><x-icon name="eye" /><span class="nav-lbl">View marketplace</span></a>
            <a class="nav {{ $active === 'Settings' ? 'on' : '' }}" href="{{ route('settings.index') }}"><x-icon name="settings" /><span class="nav-lbl">Settings</span></a>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="nav" type="submit"><x-icon name="log-out" /><span class="nav-lbl">Log out</span></button></form>
            {{-- Collapse sidebar (owner request, 2026-12-10, screenshot): pins
                 the rail to the 64px icon-only width and disables hover
                 expansion until clicked again. No panel/sidebar icon exists
                 in resources/icons, so the two Lucide panel icons are
                 inlined here with the same stroke as <x-icon>. Hidden on
                 phones, where the sidebar is a drawer. --}}
            <button type="button" class="nav side-collapse-btn" data-side-collapse aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar">
                <span class="ic-collapse" aria-hidden="true"><svg class="i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M9 3v18"/><path d="m16 15-3-3 3-3"/></svg></span>
                <span class="ic-expand" aria-hidden="true"><svg class="i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M9 3v18"/><path d="m14 9 3 3-3 3"/></svg></span>
                <span class="nav-lbl">Collapse sidebar</span>
            </button>
        </nav>
        <main class="main">
            <x-flash />
            @if (! empty($favNav))
                <nav class="fav-row" aria-label="Favourites">
                    <span class="fav-cap">Favourites</span>
                    @foreach ($favNav as [$key, $grp, $icon, $label, $href])
                        <a class="fav-chip {{ $label === $active ? 'on' : '' }}" href="{{ $href }}"><x-icon name="star" :size="13" /> {{ $label }}</a>
                    @endforeach
                </nav>
            @endif
            {{ $slot }}
        </main>
    </div>
    <div class="nav-scrim" data-nav-close aria-hidden="true"></div>
    <script>
        // Brief 7: open / close the sidebar drawer on phones. No dependencies.
        (() => {
            const body = document.body;
            const opener = document.querySelector('[data-nav-open]');
            const nav = document.getElementById('app-nav');
            if (!opener || !nav) return;
            const set = (open) => {
                body.classList.toggle('nav-open', open);
                opener.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open) { nav.querySelector('.nav')?.focus(); } else { opener.focus(); }
            };
            opener.addEventListener('click', () => set(true));
            document.querySelectorAll('[data-nav-close]').forEach((el) => el.addEventListener('click', () => set(false)));
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && body.classList.contains('nav-open')) set(false); });
            window.matchMedia('(min-width: 721px)').addEventListener('change', (e) => { if (e.matches && body.classList.contains('nav-open')) set(false); });
        })();
        // Dashboard UI redesign: balance card eye toggle (amount <-> dots).
        // The real amount stays in the DOM; this only swaps what is shown.
        (() => {
            const card = document.querySelector('[data-bal]');
            const btn = document.querySelector('[data-bal-eye]');
            if (!card || !btn) return;
            btn.addEventListener('click', () => {
                const hidden = card.classList.toggle('bal-hidden');
                // The eye also hides every other balance amount on the
                // page (dashboard wallet card, wallet breakdown, /wallet
                // KPI cards) — they carry amount/mask pairs styled by
                // the body.bal-hidden rules in trendstar.css.
                document.body.classList.toggle('bal-hidden', hidden);
                btn.setAttribute('aria-pressed', hidden ? 'true' : 'false');
            });
        })();
        // Dashboard UI redesign: sidebar menu search. Filters nav rows by
        // label and hides a group heading when none of its rows match.
        (() => {
            const input = document.querySelector('[data-nav-search]');
            const nav = document.getElementById('app-nav');
            if (!input || !nav) return;
            input.addEventListener('input', () => {
                const q = input.value.trim().toLowerCase();
                nav.querySelectorAll(':scope > .nav-row').forEach((row) => {
                    row.style.display = (q === '' || (row.dataset.navLabel || '').includes(q)) ? '' : 'none';
                });
                let cap = null, capVisible = false;
                const finishCap = () => { if (cap && !capVisible) cap.style.display = 'none'; };
                nav.querySelectorAll(':scope > *').forEach((el) => {
                    if (el.classList.contains('nav-cap')) { finishCap(); cap = el; cap.style.display = ''; capVisible = false; return; }
                    if (el.classList.contains('nav-row') && el.style.display !== 'none') capVisible = true;
                });
                finishCap();
            });
        })();
        // Collapse sidebar (owner request, 2026-12-10): pin the rail to the
        // 64px icon-only width and disable hover expansion until clicked
        // again. The choice persists in localStorage across page loads;
        // the button is hidden on phones, where the sidebar is a drawer.
        (() => {
            const btn = document.querySelector('[data-side-collapse]');
            if (!btn) return;
            const KEY = 'trendstar:side-collapsed';
            const label = btn.querySelector('.nav-lbl');
            const apply = (collapsed) => {
                document.body.classList.toggle('side-collapsed', collapsed);
                btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                btn.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
                btn.title = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
                if (label) label.textContent = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
            };
            let collapsed = false;
            try { collapsed = localStorage.getItem(KEY) === '1'; } catch (e) { /* private mode: stay expanded */ }
            apply(collapsed);
            btn.addEventListener('click', () => {
                collapsed = !document.body.classList.contains('side-collapsed');
                try { localStorage.setItem(KEY, collapsed ? '1' : '0'); } catch (e) { /* private mode: session only */ }
                apply(collapsed);
            });
        })();
    </script>
</x-layouts.base>
