<x-layouts.base :title="$profile->display_name">
@php
    // Public fields only. Phone, email, payout numbers and documents are never loaded into this view.
    $rating = $profile->avg_rating_bps ? $profile->avg_rating_bps / 100 : (float) $profile->rating;
    $completed = max((int) $profile->completed_deals_count, (int) $profile->completed_deals);
    // Headline figure: the platform-verified average when a connected
    // account has one (WS-5C §5.12 / G12), else the self-reported
    // profile figure. The source label renders under the number.
    $avgViews = $verifiedAvgViews ?? (int) ($profile->avg_views_last_10 ?: $profile->avg_views);
    $engagement = $profile->engagement_rate_bps ? $profile->engagement_rate_bps / 100 : (float) $profile->engagement_rate;
    $categories = \App\Support\ProfileOptions::categories();
    $available = (bool) ($profile->available_for_work ?? $profile->is_available);
@endphp
<x-guest-topbar />
<div class="wrap" style="padding-top:28px;padding-bottom:56px">
    {{-- Dashboard UI redesign: two-column profile (identity | rating),
         balanced spacing per the reference mockup. No empty stars: a new
         creator gets a soft "New" pill instead of a star row with no value. --}}
    <div class="prof-grid">
        <section class="glass panel" style="padding:28px">
            <div class="row gap16" style="align-items:flex-start;flex-wrap:wrap">
                <div class="photo-lg">
                    @if ($profile->photo_path)
                        <img src="{{ \App\Support\WebpImage::url($profile->photo_path) }}" alt="{{ $profile->display_name }}">
                    @else
                        <x-avatar :initials="$profile->initials()" :seed="$profile->id" size="lg" style="width:96px;height:96px;font-size:28px" />
                    @endif
                </div>
                <div class="f1">
                    <div class="row gap8" style="flex-wrap:wrap">
                        <h1 style="font-size:28px">{{ $profile->display_name }}</h1>
                        @if ($profile->isVerified())<span class="pill blue"><x-icon name="badge-check" :size="14" />{{ $profile->verification === 'connected' ? 'Connected' : 'Verified by bio code' }}</span>@endif
                        @if ($available)<span class="pill ok"><span class="d"></span>Available for work</span>@else<span class="pill gr">Not taking work right now</span>@endif
                    </div>
                    @if ($profile->nickname)<div class="mute" style="margin-top:2px">Also known as {{ $profile->nickname }}</div>@endif
                    <div class="sm mute" style="margin-top:6px">{{ collect($profile->niches ?? [$profile->category])->map(fn ($n) => $categories[$n] ?? $n)->implode(' · ') }}@if ($profile->city) · {{ $profile->city }}@endif</div>
                    @if ($profile->bio)<p style="margin-top:12px;max-width:640px;line-height:1.6;color:var(--ink2)">{{ $profile->bio }}</p>@endif
                    <div class="row gap8" style="margin-top:14px;flex-wrap:wrap">
                        @foreach ($profile->social_handles ?? [] as $platform => $handle)
                            <span class="pill gr" style="height:28px"><x-icon :name="$platform" :size="14" />{{ $handle }}</span>
                        @endforeach
                        @foreach ($profile->languages ?? [] as $lang)
                            <span class="pill gr" style="height:28px">{{ \App\Support\ProfileOptions::LANGUAGES[$lang] ?? ucfirst($lang) }}</span>
                        @endforeach
                    </div>
                </div>
                @if ($isOwner)
                    <a class="btn gh" href="{{ route('creator.profile.edit') }}"><x-icon name="pencil" :size="16" />Edit profile</a>
                @endif
            </div>
            <div class="prof-stats cols-3">
                <div><div class="lbl">Followers</div><div class="v num">{{ \App\Support\Money::compact((int) $profile->followers_count) }}</div></div>
                <div><div class="lbl">Avg. views, last 10</div><div class="v num">{{ \App\Support\Money::compact($avgViews) }}</div><div class="xs mute" style="margin-top:2px">@if ($verifiedAvgViews !== null)Verified · {{ $verifiedAvgViewsPlatform }}@else Self-reported @endif</div></div>
                <div><div class="lbl">Engagement</div><div class="v num">{{ rtrim(rtrim(number_format($engagement, 2), '0'), '.') }}%</div></div>
            </div>
            @if ($profile->audience_age_range || ! empty($profile->audience_locations))
                <div class="sm mute" style="margin-top:14px"><x-icon name="users" :size="14" /> Audience: @if ($profile->audience_age_range)mostly {{ $profile->audience_age_range }}@endif @if (! empty($profile->audience_locations))in {{ implode(', ', $profile->audience_locations) }}@endif</div>
            @endif
        </section>
        <section class="glass panel" style="padding:28px">
            <div class="sec-title"><h3>Rating &amp; reviews</h3></div>
            @if ($rating > 0)
                <div style="margin-top:10px"><span class="rating-star"><x-icon name="star" :size="20" /></span> <span style="font-size:28px;font-weight:630;letter-spacing:-.02em">{{ number_format($rating, 1) }}</span> <span class="mute" style="font-size:15px">/ 5</span></div>
                <p class="xs mute" style="margin-top:6px">Average rating from completed deals.</p>
            @else
                <div style="margin-top:10px"><span class="rating-pill"><span class="dot"></span>New</span></div>
                <p class="xs mute" style="margin-top:8px">No reviews yet — reviews appear here after completed deals.</p>
            @endif
            <div class="prof-stats">
                <div><div class="lbl">Completed deals</div><div class="v num">{{ number_format($completed) }}</div></div>
                <div><div class="lbl">TrendScore</div><div class="v num">{{ (int) $profile->trend_score }}</div></div>
            </div>
        </section>
    </div>

    @if ($profile->portfolioItems->isNotEmpty())
        <section style="margin-top:28px">
            <div class="h-sec"><h2>Portfolio</h2></div>
            <div class="pgrid">
                @foreach ($profile->portfolioItems as $item)
                    <a href="{{ $item->media_url }}" target="_blank" rel="noopener noreferrer nofollow" class="ccard">
                        <div class="th tone-{{ $profile->category }} prof-thumb">
                            @if ($item->thumbnail_path)<img src="{{ \App\Support\WebpImage::url($item->thumbnail_path) }}" alt="{{ $item->title }}" loading="lazy">@else<div class="th-empty"><span class="b">{{ $item->title }}</span><span class="xs">No preview image</span></div>@endif
                            <div class="shade"></div>
                            @if ($item->platform)<div class="plat"><span><x-icon :name="$item->platform" :size="12" /></span></div>@endif
                            @if ($item->views_at_upload)<span class="dur">{{ \App\Support\Money::compact((int) $item->views_at_upload) }} views · self-reported</span>@endif
                        </div>
                        <div class="meta"><div class="b sm">{{ $item->title }}</div></div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <div class="grid" style="grid-template-columns:1fr 1fr;gap:16px;margin-top:28px;align-items:start">
        <section class="glass panel">
            <h3>Rate card</h3>
            @forelse ($profile->creatorPackages as $package)
                <div class="irow"><div class="f1"><div class="b">{{ $package->title }}</div>
                    <div class="xs mute">@foreach ($package->creatorPackageItems as $item){{ $item->quantity }} × {{ \App\Support\ProfileOptions::DELIVERABLE_TYPES[$item->deliverable_type] ?? $item->deliverable_type }} on {{ \App\Support\ProfileOptions::PLATFORMS[$item->platform] ?? $item->platform }}@if (! $loop->last), @endif @endforeach</div></div>
                    <span class="b num">{{ \App\Support\Money::format((int) $package->bundle_price_minor, $package->currency) }}</span></div>
            @empty
                <p class="mute sm" style="padding:10px 0">No rate card yet.</p>
            @endforelse
        </section>
        <section class="glass panel">
            <h3>Custom services</h3>
            @forelse ($profile->customServices as $service)
                <div class="irow"><div class="f1"><div class="b">{{ $service->title }}</div>
                    <div class="xs mute">{{ implode(', ', $service->deliverables ?? []) }} · Delivered in {{ $service->delivery_days }} days · {{ $service->revisions_included }} revisions</div></div>
                    <span class="b num">{{ $service->pricing_mode === 'starting_from' ? 'From ' : '' }}{{ \App\Support\Money::format((int) $service->price_minor, $service->currency) }}</span></div>
            @empty
                <p class="mute sm" style="padding:10px 0">No custom services yet.</p>
            @endforelse
        </section>
    </div>

    <section class="glass panel" style="margin-top:16px">
        <h3>Next 30 days</h3>
        <div class="cal" style="margin-top:12px">
            @foreach ($availabilityWindow as $day)
                <span class="{{ $day['status'] ?? 'blocked' }}" title="{{ \App\Support\ProfileOptions::AVAILABILITY_STATUSES[$day['status'] ?? 'blocked'] ?? 'Not taking work' }}"><b>{{ $day['date']->format('j') }}</b> {{ $day['date']->format('M') }}</span>
            @endforeach
        </div>
    </section>

    <div class="note" style="margin-top:16px"><x-icon name="lock" :size="16" /><span>Contact details stay private. Hire through TrendStar to chat, share drafts and pay through escrow.</span></div>
</div>
</x-layouts.base>
