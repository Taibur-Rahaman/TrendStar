<x-layouts.base :title="$campaign->title">
<x-guest-topbar />
<x-flash />
<div class="wrap" style="max-width:900px;padding-top:28px;padding-bottom:48px">
    @php $brand = $campaign->owner?->brandProfile; @endphp
    <div class="glass panel" style="padding:28px">
        <div class="row gap10">
            <x-avatar :initials="$brand?->initials() ?? $campaign->owner->initials()" :seed="$campaign->user_id" size="lg" />
            <div><div class="b">{{ $brand?->company_name ?? $campaign->owner->name }}</div><div class="xs mute">{{ config('trendstar.categories')[$campaign->category] ?? $campaign->category }} · Posted {{ $campaign->created_at->diffForHumans() }}</div></div>
        </div>
        <h1 style="font-size:28px;margin:18px 0 10px">{{ $campaign->title }}</h1>
        @if ($campaign->brief)<p style="color:var(--ink2);line-height:1.6">{{ $campaign->brief }}</p>@endif
        <div class="dl">@foreach ($campaign->deliverables ?? [] as $d)<span class="pill gr">{{ $d }}</span>@endforeach</div>
        <div class="kv">
            <div><div class="lbl">Budget</div><div class="v">{{ \App\Support\Money::range((int) $campaign->budget_min_minor, (int) $campaign->budget_max_minor, $campaign->currency) }}</div></div>
            <div><div class="lbl">Deadline</div><div class="v">{{ $campaign->deadline?->format('M j, Y') ?? 'Flexible' }}</div></div>
            <div><div class="lbl">Applicants</div><div class="v">{{ $campaign->applications_count }}</div></div>
        </div>
    </div>

    <div class="glass panel" id="apply" style="margin-top:16px;padding:24px">
        <h3>Apply to this campaign</h3>
        @guest
            <p class="mute" style="margin:8px 0 14px">Log in or create a free account to apply.</p>
            <div class="row gap8"><a class="btn or" href="{{ route('login') }}">Log in to apply</a><a class="btn gh" href="{{ route('register', ['as' => 'creator']) }}">Join as creator</a></div>
        @else
            @if ($isOwner)
                <div class="lockbox" style="margin-top:12px"><x-icon name="lock" :size="16" />This is your campaign. You can't apply to it, even in Creator mode.</div>
            @elseif (! $canApply)
                <div class="lockbox" style="margin-top:12px"><x-icon name="info" :size="16" />{{ $applyDenial }}</div>
                @if ($campaign->isClipping())
                    <div style="margin-top:12px"><a class="btn gh" href="{{ route('clipping.campaigns.show', $campaign) }}"><x-icon name="video" :size="16" />View the clipping campaign</a></div>
                @endif
            @else
                <form method="post" action="{{ route('campaigns.apply', $campaign) }}">
                    @csrf
                    <div class="fld"><label for="quoted_rate">Your rate ({{ $campaign->currency }})</label>
                        <input class="inp" id="quoted_rate" name="quoted_rate" type="number" min="100" step="1" value="{{ old('quoted_rate') }}" required>
                        <div class="xs mute" style="margin-top:6px">The brand pays this amount. TrendStar keeps {{ config('trendstar.creator_commission_percent') }}%, and gives {{ config('trendstar.monthly_cashback_percent') }}% back from your 2nd deal of the month.</div>
                        @error('quoted_rate')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label for="message">Message to the brand</label>
                        <textarea class="inp" id="message" name="message" maxlength="2000">{{ old('message') }}</textarea>
                        @error('message')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <button class="btn or" type="submit" style="margin-top:16px">Send application</button>
                </form>
            @endif
        @endguest
    </div>

    @if ($isOwner)
    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>Applications ({{ $applications->count() }})</h3>
        @if ($applications->isEmpty())
            <p class="mute" style="margin-top:10px">No applications yet.</p>
        @endif
        @foreach ($applications as $application)
            <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line);margin-top:10px">
                <span><strong>{{ $application->creator->name }}</strong> — {{ \App\Support\Money::format((int) $application->quoted_rate_minor, $campaign->currency) }} · {{ ucfirst($application->status) }}@if ($application->message)<br><span class="mute">{{ $application->message }}</span>@endif</span>
                <span class="row gap8">
                    @if ($application->status === 'pending')
                        <form method="post" action="{{ route('campaigns.applications.shortlist', [$campaign, $application]) }}">@csrf<button class="btn gh" type="submit">Shortlist</button></form>
                        <form method="post" action="{{ route('campaigns.applications.reject', [$campaign, $application]) }}">@csrf<button class="btn gh" type="submit">Reject</button></form>
                    @endif
                </span>
            </div>
            @if (in_array($application->status, ['pending', 'shortlisted'], true))
                <form method="post" action="{{ route('campaigns.applications.hire', [$campaign, $application]) }}" style="padding:14px 0 12px;border-top:1px solid var(--line)">
                    @csrf
                    <div class="lbl" style="margin-bottom:8px">Hire {{ $application->creator->name }} — add-ons are optional and added to the quoted rate</div>
                    <div class="choices" style="margin-bottom:10px">
                        @foreach (\App\Domain\Deals\AddonCatalog::codes() as $code)
                            <label><input type="checkbox" name="addons[{{ $code }}][code]" value="{{ $code }}" data-whitelist-toggle="{{ $code === 'whitelisting' ? '1' : '0' }}" @checked(in_array($code, collect(old('addons', []))->pluck('code')->all(), true))> {{ \App\Domain\Deals\AddonCatalog::labelFor($code) }}@if ($code === 'whitelisting') (30–50% of base — pick the rate below)@else (+{{ \App\Support\Money::format(\App\Domain\Deals\AddonCatalog::priceFor($code, (int) $application->quoted_rate_minor), $campaign->currency) }})@endif</label>
                        @endforeach
                    </div>
                    <div class="fld" style="margin:0 0 10px;max-width:240px"><label for="wl-rate-{{ $application->id }}">Whitelisting rate (only when whitelisting is ticked)</label>
                        <select class="inp" id="wl-rate-{{ $application->id }}" name="addons[whitelisting][rate]" data-whitelist-rate disabled>
                            @foreach (\App\Domain\Deals\AddonCatalog::WHITELISTING_RATES as $rate)
                                <option value="{{ $rate }}" @selected((int) old('addons.whitelisting.rate', \App\Domain\Deals\AddonCatalog::DEFAULT_WHITELISTING_RATE) === $rate)>{{ $rate }}%</option>
                            @endforeach
                        </select></div>
                    <div class="choices" style="margin-bottom:12px">
                        <label><input type="radio" name="milestone_mode" value="full_upfront" @checked(old('milestone_mode', 'full_upfront') === 'full_upfront')> Pay everything upfront</label>
                        <label><input type="radio" name="milestone_mode" value="split_50_50" @checked(old('milestone_mode') === 'split_50_50')> 50/50 — half now, half on approval</label>
                    </div>
                    @error('addons')<div class="ferr">{{ $message }}</div>@enderror
                    @error('milestone_mode')<div class="ferr">{{ $message }}</div>@enderror
                    <button class="btn or" type="submit">Hire</button>
                </form>
            @endif
        @endforeach
    </div>
    <script>
        // A whitelisting rate must only submit when whitelisting itself is
        // ticked — otherwise the hire request fails validation (rate with no
        // add-on code). No dependencies.
        document.querySelectorAll('[data-whitelist-toggle="1"]').forEach((box) => {
            const form = box.closest('form');
            const rate = form?.querySelector('[data-whitelist-rate]');
            if (!rate) return;
            const sync = () => { rate.disabled = !box.checked; };
            box.addEventListener('change', sync);
            sync();
        });
    </script>
    @endif
</div>
</x-layouts.base>
