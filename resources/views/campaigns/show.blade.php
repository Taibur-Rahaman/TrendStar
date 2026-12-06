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
</div>
</x-layouts.base>

    @if ($isOwner && $applications->isNotEmpty())
    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>Applications ({{ $applications->count() }})</h3>
        @foreach ($applications as $application)
            <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line);margin-top:10px">
                <span><strong>{{ $application->creator->name }}</strong> — {{ \App\Support\Money::format((int) $application->quoted_rate_minor, $campaign->currency) }} · {{ ucfirst($application->status) }}@if ($application->message)<br><span class="mute">{{ $application->message }}</span>@endif</span>
                <span class="row gap8">
                    @if ($application->status === 'pending')
                        <form method="post" action="{{ route('campaigns.applications.shortlist', [$campaign, $application]) }}">@csrf<button class="btn gh" type="submit">Shortlist</button></form>
                        <form method="post" action="{{ route('campaigns.applications.reject', [$campaign, $application]) }}">@csrf<button class="btn gh" type="submit">Reject</button></form>
                    @endif
                    @if (in_array($application->status, ['pending', 'shortlisted'], true))
                        <form method="post" action="{{ route('campaigns.applications.hire', [$campaign, $application]) }}">@csrf
                            <input type="hidden" name="milestone_mode" value="full_upfront">
                            <button class="btn or" type="submit">Hire</button></form>
                    @endif
                </span>
            </div>
        @endforeach
    </div>
    @endif
