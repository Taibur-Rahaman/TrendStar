<x-app-shell title="Invite & Earn" active="Invite & Earn">
    <div class="hd">
        <div>
            <div class="lbl">Invite & Earn</div>
            <h1 style="margin-top:4px">Bring a brand, earn on its deals</h1>
        </div>
    </div>

    @if ($light)
        <div class="glass panel row" style="gap:14px;flex-wrap:wrap;margin-bottom:16px" data-light-view>
            <x-icon name="sparkles" />
            <div style="flex:1;min-width:220px">
                <div class="b">You joined through an invite</div>
                <div class="xs mute">This is your area for now. Set up a profile or close your first deal and the rest of TrendStar opens up.</div>
            </div>
            <a class="btn or" href="{{ route('creator.profile.edit') }}"><x-icon name="user" :size="16" />Creator profile</a>
            <a class="btn gh" href="{{ route('brand.profile.edit') }}"><x-icon name="briefcase" :size="16" />Brand profile</a>
        </div>
    @endif

    <div class="glass panel invite-hero">
        <div class="invite-hero-copy">
            <span class="pill or"><x-icon name="gift" :size="12" />Your link</span>
            <h2 style="margin-top:12px;font-size:22px;letter-spacing:-.02em">Share it with a brand you know</h2>
            <p class="sm mute" style="margin-top:6px">When a brand signs up through your link and completes deals here, you earn a share of those deals. Your code never changes.</p>
        </div>
        <div class="invite-link">
            <div class="xs mute">Your code</div>
            <div class="mono b" style="font-size:22px;letter-spacing:1.5px;margin-top:2px" data-invite-code>{{ $code }}</div>
            <div class="xs mute" style="margin-top:12px">Your link</div>
            <div class="row" style="gap:8px;margin-top:4px">
                <input class="inp mono" value="{{ $shareUrl }}" readonly aria-label="Your link" data-invite-url style="min-width:0;flex:1">
                <button type="button" class="btn or" data-copy><x-icon name="check" :size="14" /><span>Copy</span></button>
            </div>
        </div>
    </div>

    <div class="k4" style="margin-top:16px">
        <div class="glass kpi"><span class="lbl">Balance to be paid</span><div class="v num">{{ \App\Support\Money::format($unpaid, $currency) }}</div><div class="s">Paid out monthly</div></div>
        <div class="glass kpi"><span class="lbl">Paid to you so far</span><div class="v num">{{ \App\Support\Money::format($paid, $currency) }}</div><div class="s">All time</div></div>
        <div class="glass kpi"><span class="lbl">Brands you brought</span><div class="v num">{{ number_format($brandCount) }}</div><div class="s">Linked to your code</div></div>
        <div class="glass kpi"><span class="lbl">Invited by</span><div class="v" style="font-size:18px">{{ $invitedBy ?? '—' }}</div><div class="s">{{ $invitedBy ? 'The person whose link you used' : 'You joined directly' }}</div></div>
    </div>

    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));margin-top:16px;align-items:start">
        <div class="glass panel">
            <h3>Earnings by brand</h3>
            <table style="margin-top:10px">
                <thead><tr><th>Brand</th><th>Joined</th><th>Deals</th><th>Earned</th></tr></thead>
                <tbody>
                @forelse ($perBrand as $row)
                    <tr>
                        <td class="b">{{ $row['name'] }}</td>
                        <td class="sm">{{ $row['since']?->format('d M Y') }}</td>
                        <td class="mono sm">{{ $row['deals'] }}</td>
                        <td class="mono sm">{{ \App\Support\Money::format($row['earned'], $currency) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="mute" style="white-space:normal">No brands yet. Share your link to get started.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="glass panel">
            <h3>Recent earnings</h3>
            @forelse ($recent as $item)
                <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line);gap:10px">
                    <span class="sm"><span class="b">{{ $item['brand'] }}</span> <span class="mute xs">{{ $item['date']?->format('d M Y') }}</span></span>
                    <span class="row" style="gap:8px"><span class="mono sm">{{ \App\Support\Money::format($item['amount'], $currency) }}</span><span class="pill {{ $item['paid'] ? 'ok' : 'gr' }}">{{ $item['paid'] ? 'Paid' : 'Pending' }}</span></span>
                </div>
            @empty
                <p class="sm mute" style="padding:10px 0">Nothing yet. Earnings show up here after a brand's deal is completed.</p>
            @endforelse
        </div>
    </div>

    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));margin-top:16px;align-items:start">
        <div class="glass panel">
            <h3>How it works</h3>
            <div class="invite-steps">
                <div class="invite-step"><span class="invite-step-n">1</span><div><div class="b sm">Share your link</div><div class="xs mute">Send it to a brand owner you know.</div></div></div>
                <div class="invite-step"><span class="invite-step-n">2</span><div><div class="b sm">They sign up and hire</div><div class="xs mute">The link is recorded once, when they join.</div></div></div>
                <div class="invite-step"><span class="invite-step-n">3</span><div><div class="b sm">You earn on completed deals</div><div class="xs mute">Shown here once each deal is done, then paid monthly.</div></div></div>
            </div>
        </div>
        <div class="glass panel">
            <div class="row sb"><h3>Joining bonus</h3><span class="pill gr">{{ $bonusMinor > 0 ? 'Active' : 'Not active yet' }}</span></div>
            <p class="sm mute" style="margin-top:6px">{{ $bonusMinor > 0 ? 'A one-time bonus when a brand you brought completes its first deal.' : 'There is no joining bonus right now. If one starts, it will show here.' }}</p>
            @foreach ($bonusRows as $bonus)
                <div class="row sb sm" style="padding:8px 0;border-top:1px solid var(--line)"><span>{{ $bonus->brandProfile?->company_name ?? '—' }}</span><span class="pill gr">{{ $bonus->isPayable() ? 'Payable' : 'Not payable' }}</span></div>
            @endforeach
        </div>
    </div>

    <script>
        (() => {
            const btn = document.querySelector('[data-copy]');
            const field = document.querySelector('[data-invite-url]');
            if (!btn || !field) return;
            btn.addEventListener('click', async () => {
                try { await navigator.clipboard.writeText(field.value); } catch (e) { field.select(); document.execCommand('copy'); }
                btn.querySelector('span').textContent = 'Copied';
                setTimeout(() => { btn.querySelector('span').textContent = 'Copy'; }, 1800);
            });
        })();
    </script>
</x-app-shell>
