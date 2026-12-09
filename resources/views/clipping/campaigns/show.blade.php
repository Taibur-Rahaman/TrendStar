<x-layouts.base :title="$campaign->title">
<x-guest-topbar />
<x-flash />
<div class="wrap" style="max-width:900px;padding-top:28px;padding-bottom:48px">
    <div class="glass panel" style="padding:28px">
        <div class="row gap10">
            <x-avatar :initials="$campaign->owner->initials()" :seed="$campaign->user_id" size="lg" />
            <div><div class="b">{{ $campaign->owner->brandProfile?->company_name ?? $campaign->owner->name }}</div><div class="xs mute">{{ config('trendstar.categories')[$campaign->category] ?? $campaign->category }} · Clipping · Posted {{ $campaign->created_at->diffForHumans() }}</div></div>
        </div>
        <h1 style="font-size:28px;margin:18px 0 10px">{{ $campaign->title }}</h1>
        @if ($campaign->brief)<p style="color:var(--ink2);line-height:1.6">{{ $campaign->brief }}</p>@endif
        <div class="kv">
            <div><div class="lbl">Rate per 1,000 views</div><div class="v">{{ \App\Support\Money::format((int) $campaign->clipping_rate_per_1000_minor, $campaign->currency) }}</div></div>
            <div><div class="lbl">Minimum rate</div><div class="v">{{ \App\Support\Money::format((int) $floorMinor, $campaign->currency) }}</div></div>
            <div><div class="lbl">Escrow budget</div><div class="v">{{ \App\Support\Money::format((int) $campaign->budget_max_minor, $campaign->currency) }}</div></div>
            <div><div class="lbl">Applicants</div><div class="v">{{ $campaign->applications_count }}</div></div>
        </div>
        @if ($campaign->clipping_video_url)<p style="margin-top:14px"><a href="{{ $campaign->clipping_video_url }}" target="_blank" rel="noopener">Watch the video</a></p>@endif
    </div>

    <div class="glass panel" id="apply" style="margin-top:16px;padding:24px">
        <h3>Apply to this clipping campaign</h3>
        <p class="mute" style="margin:8px 0 14px">Only creators with a verified handle can apply. You post the video on your own page and are paid per 1,000 views over 30 days.</p>
        @guest
            <div class="row gap8"><a class="btn or" href="{{ route('login') }}">Log in to apply</a><a class="btn gh" href="{{ route('register', ['as' => 'creator']) }}">Join as creator</a></div>
        @else
            @if ($isOwner)
                <div class="lockbox" style="margin-top:12px"><x-icon name="lock" :size="16" />This is your campaign. You can't apply to it, even in Creator mode.</div>
            @else
                @error('apply')<div class="ferr">{{ $message }}</div>@enderror
                @if (! $isVerifiedCreator)
                    <div class="lockbox" style="margin-top:12px"><x-icon name="lock" :size="16" />Only creators with a verified handle can apply to clipping campaigns. <a href="{{ route('creator.bio.index') }}" style="color:var(--or-d);font-weight:550">Verify your handle first</a>.</div>
                @else
                    <form method="post" action="{{ route('clipping.campaigns.apply', $campaign) }}">
                        @csrf
                        <div class="fld"><label for="message">Message to the brand (optional)</label>
                            <textarea class="inp" id="message" name="message" maxlength="2000">{{ old('message') }}</textarea></div>
                        <button class="btn or" type="submit" style="margin-top:16px">Apply as a verified creator</button>
                    </form>
                @endif
            @endif
        @endguest
    </div>
</div>
</x-layouts.base>
