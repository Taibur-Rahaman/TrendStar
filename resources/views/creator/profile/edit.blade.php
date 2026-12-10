<x-app-shell title="My creator profile" active="My profile">
    @php
        $handles = old('handles', $profile?->social_handles ?? []);
        $niches = old('niches', $profile?->niches ?? []);
        $languages = old('languages', $profile?->languages ?? []);
        $engagement = $profile ? ($profile->engagement_rate_bps ? $profile->engagement_rate_bps / 100 : (float) $profile->engagement_rate) : null;
        $rating = $profile ? ($profile->avg_rating_bps ? $profile->avg_rating_bps / 100 : (float) $profile->rating) : 0;
        $completed = $profile ? max((int) $profile->completed_deals_count, (int) $profile->completed_deals) : 0;
    @endphp

    <div class="hd">
        <div>
            <div class="lbl">Creator</div>
            <h1 style="margin-top:4px">{{ $profile ? 'Edit your profile' : 'Create your creator profile' }}</h1>
        </div>
        @if ($profile)
            <a class="btn gh" href="{{ route('creators.show', $profile) }}"><x-icon name="eye" :size="16" />View public profile</a>
        @endif
    </div>

    @if ($profile)
        {{-- Dashboard UI redesign: two-column summary (identity | rating).
             No empty stars: a new creator gets a soft "New creator — no
             reviews yet" pill instead of "No reviews yet" text. --}}
        <div class="prof-grid">
            <section class="glass panel">
                <div class="sec-title"><h3>Your profile</h3><a class="btn gh sm" href="{{ route('creators.show', $profile) }}"><x-icon name="eye" :size="14" />View public profile</a></div>
                <div class="row gap12" style="margin-top:12px;align-items:center">
                    <div class="photo-lg" style="width:56px;height:56px">
                        @if ($profile->photo_path)
                            <img src="{{ \App\Support\WebpImage::url($profile->photo_path) }}" alt="Your profile photo">
                        @else
                            <x-avatar :initials="$profile->initials()" :seed="$profile->id" size="lg" style="width:56px;height:56px;font-size:18px" />
                        @endif
                    </div>
                    <div class="f1">
                        <div class="b" style="font-size:16px">{{ $profile->display_name }}</div>
                        @if ($profile->nickname)<div class="xs mute">Also known as {{ $profile->nickname }}</div>@endif
                        <div class="xs mute" style="margin-top:2px">{{ collect($profile->niches ?? [$profile->category])->map(fn ($n) => $categories[$n] ?? $n)->implode(' · ') }}@if ($profile->city) · {{ $profile->city }}@endif</div>
                    </div>
                    @if ($profile->available_for_work)<span class="pill ok"><span class="d"></span>Available</span>@else<span class="pill gr">Not taking work</span>@endif
                </div>
            </section>
            <section class="glass panel">
                <div class="sec-title"><h3>Rating &amp; reviews</h3></div>
                @if ($rating > 0)
                    <div style="margin-top:10px"><span class="rating-star"><x-icon name="star" :size="18" /></span> <span style="font-size:26px;font-weight:630;letter-spacing:-.02em">{{ number_format($rating, 1) }}</span></div>
                    <p class="xs mute" style="margin-top:6px">Average rating from completed deals.</p>
                @else
                    <div style="margin-top:10px"><span class="rating-pill"><span class="dot"></span>New creator — no reviews yet</span></div>
                    <p class="xs mute" style="margin-top:8px">Reviews appear here after your first completed deals.</p>
                @endif
                <div class="prof-stats">
                    <div><div class="lbl">Completed deals</div><div class="v num">{{ number_format($completed) }}</div></div>
                    <div><div class="lbl">TrendScore</div><div class="v num">{{ (int) $profile->trend_score }}<span class="mute" style="font-size:13px;font-weight:500">/100</span></div></div>
                </div>
            </section>
        </div>
    @endif

    {{-- Main profile: one form creates the profile, then edits it --}}
    <form class="glass panel" method="post" action="{{ route('creator.profile.save') }}" enctype="multipart/form-data" novalidate>
        @csrf
        <div class="sec-title"><h3>Profile</h3><span class="xs mute">Shown to brands</span></div>

        <div class="row gap16" style="margin-top:12px">
            <div class="photo-lg">
                @if ($profile?->photo_path)
                    <img src="{{ \App\Support\WebpImage::url($profile->photo_path) }}" alt="Your profile photo">
                @else
                    <x-avatar :initials="$profile?->initials() ?: $user->initials()" :seed="$user->id" size="lg" style="width:96px;height:96px;font-size:28px" />
                @endif
            </div>
            <div class="fld" style="margin:0">
                <label for="photo">Profile photo</label>
                <input class="inp" id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" style="padding-top:9px">
                <div class="xs mute" style="margin-top:6px">JPG, PNG or WebP up to 5 MB. Saved as WebP, location data removed.</div>
                @error('photo')<div class="ferr">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="fgrid">
            <div class="fld"><label for="display_name">Full name</label>
                <input class="inp" id="display_name" name="display_name" value="{{ old('display_name', $profile?->display_name ?? $user->name) }}" required maxlength="120">
                @error('display_name')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="nickname">Nickname</label>
                <input class="inp" id="nickname" name="nickname" value="{{ old('nickname', $profile?->nickname) }}" maxlength="60">
                @error('nickname')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld span2"><label for="bio">Short bio</label>
                <textarea class="inp" id="bio" name="bio" maxlength="280" style="height:84px">{{ old('bio', $profile?->bio) }}</textarea>
                @error('bio')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="city">City</label>
                <input class="inp" id="city" name="city" value="{{ old('city', $profile?->city) }}" maxlength="60">
                @error('city')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label class="row gap8" style="margin-top:28px;font-weight:500"><input type="hidden" name="available_for_work" value="0"><input type="checkbox" name="available_for_work" value="1" @checked(old('available_for_work', $profile?->available_for_work ?? true))> Available for new work</label></div>
            <div class="fld span2"><span class="lbl" style="display:block;margin-bottom:6px;font-weight:550;color:var(--ink2)">Niches (up to 3, first one is your main niche)</span>
                <div class="choices">
                    @foreach ($categories as $key => $label)
                        <label><input type="checkbox" name="niches[]" value="{{ $key }}" @checked(in_array($key, $niches, true))>{{ $label }}</label>
                    @endforeach
                </div>
                @error('niches')<div class="ferr">{{ $message }}</div>@enderror @error('niches.*')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld span2"><span class="lbl" style="display:block;margin-bottom:6px;font-weight:550;color:var(--ink2)">Languages you make content in</span>
                <div class="choices">
                    @foreach (\App\Support\ProfileOptions::LANGUAGES as $key => $label)
                        <label><input type="checkbox" name="languages[]" value="{{ $key }}" @checked(in_array($key, $languages, true))>{{ $label }}</label>
                    @endforeach
                </div>
                @error('languages')<div class="ferr">{{ $message }}</div>@enderror</div>
        </div>

        <div class="sec-title" style="margin-top:22px"><h3>Social handles and reach</h3></div>
        <div class="fgrid">
            @foreach (\App\Support\ProfileOptions::PLATFORMS as $key => $label)
                <div class="fld"><label for="handle-{{ $key }}" style="display:flex;align-items:center;gap:6px"><x-icon :name="$key" :size="14" />{{ $label }} handle</label>
                    <input class="inp" id="handle-{{ $key }}" name="handles[{{ $key }}]" value="{{ $handles[$key] ?? '' }}" placeholder="@yourname" maxlength="100">
                    @error('handles.'.$key)<div class="ferr">{{ $message }}</div>@enderror</div>
            @endforeach
            <div class="fld"><label for="followers_count">Followers / subscribers (all platforms)</label>
                <input class="inp" id="followers_count" type="number" min="0" name="followers_count" value="{{ old('followers_count', $profile?->followers_count) }}">
                @error('followers_count')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="avg_views_last_10">Average views, last 10 posts</label>
                <input class="inp" id="avg_views_last_10" type="number" min="0" name="avg_views_last_10" value="{{ old('avg_views_last_10', $profile?->avg_views_last_10 ?: $profile?->avg_views) }}">
                @error('avg_views_last_10')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="engagement_rate">Engagement rate (%)</label>
                <input class="inp" id="engagement_rate" type="number" min="0" max="100" step="0.01" name="engagement_rate" value="{{ old('engagement_rate', $engagement) }}">
                @error('engagement_rate')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="audience_age_range">Main audience age</label>
                <select class="inp" id="audience_age_range" name="audience_age_range">
                    <option value="">Not set</option>
                    @foreach (\App\Support\ProfileOptions::AUDIENCE_AGE_RANGES as $range)
                        <option value="{{ $range }}" @selected(old('audience_age_range', $profile?->audience_age_range) === $range)>{{ $range }}</option>
                    @endforeach
                </select>
                @error('audience_age_range')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld span2"><label for="audience_locations">Main audience locations</label>
                <input class="inp" id="audience_locations" name="audience_locations" value="{{ old('audience_locations', implode(', ', $profile?->audience_locations ?? [])) }}" placeholder="Dhaka, Chattogram, Sylhet" maxlength="200">
                <div class="xs mute" style="margin-top:6px">Up to 5, separated by commas.</div>
                @error('audience_locations')<div class="ferr">{{ $message }}</div>@enderror</div>
        </div>

        <div class="note" style="margin-top:18px"><x-icon name="lock" :size="16" /><span>Your phone, email, bKash / Nagad numbers and verification documents are private. They are never shown on your public profile.</span></div>
        <div class="row gap8" style="margin-top:18px"><button class="btn or" type="submit">{{ $profile ? 'Save profile' : 'Create profile' }}</button>
            @if ($profile)<a class="btn gh" href="{{ route('creator.bio.index') }}"><x-icon name="shield-check" :size="16" />Verify your handles</a>@endif</div>
    </form>

    @if ($profile)
        {{-- Rate card (CreatorPackage + CreatorPackageItem) --}}
        <section class="glass panel" id="rate-card" style="margin-top:16px">
            <div class="sec-title"><h3>Rate card</h3><span class="xs mute">Brands see the price you set</span></div>
            @forelse ($profile->creatorPackages as $package)
                <div class="irow">
                    <div class="f1">
                        <div class="b">{{ $package->title }}</div>
                        <div class="xs mute">@foreach ($package->creatorPackageItems as $item){{ $item->quantity }} × {{ \App\Support\ProfileOptions::DELIVERABLE_TYPES[$item->deliverable_type] ?? $item->deliverable_type }} on {{ \App\Support\ProfileOptions::PLATFORMS[$item->platform] ?? $item->platform }}@if (! $loop->last), @endif @endforeach</div>
                    </div>
                    <span class="b num">{{ \App\Support\Money::format((int) $package->bundle_price_minor, $package->currency) }}</span>
                    <form method="post" action="{{ route('creator.profile.packages.destroy', $package->id) }}">@csrf @method('DELETE')<button class="btn gh sm" type="submit" aria-label="Remove {{ $package->title }}"><x-icon name="trash-2" :size="14" />Remove</button></form>
                </div>
            @empty
                <p class="mute sm" style="padding:10px 0">No rate card items yet.</p>
            @endforelse
            <form method="post" action="{{ route('creator.profile.packages.store') }}" style="border-top:1px solid var(--line);margin-top:6px" novalidate>
                @csrf
                <div class="fgrid">
                    <div class="fld"><label for="pkg-title">Name</label><input class="inp" id="pkg-title" name="title" placeholder="Dedicated Reel" maxlength="120" value="{{ old('title') }}">
                        @error('title', 'package')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label for="pkg-price">Price (BDT)</label><input class="inp" id="pkg-price" type="number" min="100" name="bundle_price" value="{{ old('bundle_price') }}">
                        @error('bundle_price', 'package')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @for ($i = 0; $i < 3; $i++)
                        <div class="fld span2 row gap8" style="align-items:flex-end">
                            <div class="f1"><label for="pkg-type-{{ $i }}">Deliverable {{ $i + 1 }}</label>
                                <select class="inp" id="pkg-type-{{ $i }}" name="items[{{ $i }}][deliverable_type]"><option value="">None</option>@foreach (\App\Support\ProfileOptions::DELIVERABLE_TYPES as $k => $l)<option value="{{ $k }}" @selected(old('items.'.$i.'.deliverable_type') === $k)>{{ $l }}</option>@endforeach</select></div>
                            <div class="f1"><label for="pkg-platform-{{ $i }}">Platform</label>
                                <select class="inp" id="pkg-platform-{{ $i }}" name="items[{{ $i }}][platform]"><option value="">None</option>@foreach (\App\Support\ProfileOptions::PLATFORMS as $k => $l)<option value="{{ $k }}" @selected(old('items.'.$i.'.platform') === $k)>{{ $l }}</option>@endforeach</select></div>
                            <div style="width:90px"><label for="pkg-qty-{{ $i }}">Qty</label><input class="inp" id="pkg-qty-{{ $i }}" type="number" min="1" max="20" name="items[{{ $i }}][quantity]" value="{{ old('items.'.$i.'.quantity', 1) }}"></div>
                        </div>
                    @endfor
                    @error('items', 'package')<div class="ferr span2" id="pkg-items-hint">{{ $message }}</div>@enderror
                </div>
                <button class="btn dk sm" type="submit" style="margin-top:14px"><x-icon name="plus" :size="14" />Add to rate card</button>
            </form>
            <script>
                // The "add at least one deliverable" hint is server-rendered once
                // after a failed submit, so it never re-evaluates as the user
                // fixes the form. Hide it live as soon as any row has both a
                // deliverable type and a platform selected. No dependencies.
                (() => {
                    const hint = document.getElementById('pkg-items-hint');
                    if (!hint) return;
                    const check = () => {
                        let valid = false;
                        for (let i = 0; i < 3; i++) {
                            const type = document.getElementById('pkg-type-' + i);
                            const platform = document.getElementById('pkg-platform-' + i);
                            if (type && platform && type.value !== '' && platform.value !== '') { valid = true; break; }
                        }
                        hint.style.display = valid ? 'none' : '';
                    };
                    for (let i = 0; i < 3; i++) {
                        document.getElementById('pkg-type-' + i)?.addEventListener('change', check);
                        document.getElementById('pkg-platform-' + i)?.addEventListener('change', check);
                    }
                    check();
                })();
            </script>
        </section>

        {{-- Custom services (CustomService) --}}
        <section class="glass panel" id="services" style="margin-top:16px">
            <div class="sec-title"><h3>Custom services</h3><span class="xs mute">Your own service, your own price</span></div>
            @forelse ($profile->customServices as $service)
                <div class="irow">
                    <div class="f1">
                        <div class="row gap8"><span class="b">{{ $service->title }}</span>@if ($service->status !== 'active')<span class="pill gr">Paused</span>@endif</div>
                        <div class="xs mute">{{ implode(', ', $service->deliverables ?? []) }} · {{ $service->delivery_days }} days · {{ $service->revisions_included }} revisions</div>
                    </div>
                    <span class="b num">{{ $service->pricing_mode === 'starting_from' ? 'From ' : '' }}{{ \App\Support\Money::format((int) $service->price_minor, $service->currency) }}</span>
                    <form method="post" action="{{ route('creator.profile.services.toggle', $service->id) }}">@csrf @method('PATCH')<button class="btn gh sm" type="submit"><x-icon :name="$service->status === 'active' ? 'pause' : 'play'" :size="14" />{{ $service->status === 'active' ? 'Pause' : 'Resume' }}</button></form>
                    <form method="post" action="{{ route('creator.profile.services.destroy', $service->id) }}">@csrf @method('DELETE')<button class="btn gh sm" type="submit" aria-label="Remove {{ $service->title }}"><x-icon name="trash-2" :size="14" />Remove</button></form>
                </div>
            @empty
                <p class="mute sm" style="padding:10px 0">No custom services yet. Example: "Store visit live review" or "5 Stories + 1 Reel combo".</p>
            @endforelse
            <form method="post" action="{{ route('creator.profile.services.store') }}" style="border-top:1px solid var(--line);margin-top:6px" novalidate>
                @csrf
                <div class="fgrid">
                    <div class="fld"><label for="svc-title">Service name</label><input class="inp" id="svc-title" name="title" maxlength="120" value="{{ old('title') }}">
                        @error('title', 'service')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label for="svc-platform">Platform</label>
                        <select class="inp" id="svc-platform" name="platform">@foreach (\App\Support\ProfileOptions::PLATFORMS as $k => $l)<option value="{{ $k }}" @selected(old('platform') === $k)>{{ $l }}</option>@endforeach<option value="multi" @selected(old('platform') === 'multi')>Several platforms</option></select>
                        @error('platform', 'service')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld span2"><label for="svc-desc">Description</label><textarea class="inp" id="svc-desc" name="description" maxlength="2000" style="height:72px">{{ old('description') }}</textarea>
                        @error('description', 'service')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld span2"><label for="svc-deliverables">What you deliver</label><input class="inp" id="svc-deliverables" name="deliverables" placeholder="1 Reel, 3 Stories, caption with link" maxlength="500" value="{{ old('deliverables') }}">
                        @error('deliverables', 'service')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label for="svc-duration">Length</label><input class="inp" id="svc-duration" name="duration_text" placeholder="60 seconds" maxlength="100" value="{{ old('duration_text') }}"></div>
                    <div class="fld"><label for="svc-days">Delivery time (days)</label><input class="inp" id="svc-days" type="number" min="1" max="90" name="delivery_days" value="{{ old('delivery_days', 3) }}">
                        @error('delivery_days', 'service')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label for="svc-rev">Revisions included</label>
                        <select class="inp" id="svc-rev" name="revisions_included">@for ($r = 0; $r <= 3; $r++)<option value="{{ $r }}" @selected((int) old('revisions_included', 2) === $r)>{{ $r }}</option>@endfor</select></div>
                    <div class="fld"><label for="svc-price">Price (BDT)</label><input class="inp" id="svc-price" type="number" min="100" name="price" value="{{ old('price') }}">
                        @error('price', 'service')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld span2"><div class="choices"><label><input type="radio" name="pricing_mode" value="fixed" checked>Fixed price</label><label><input type="radio" name="pricing_mode" value="starting_from">Starting from</label></div></div>
                </div>
                <button class="btn dk sm" type="submit" style="margin-top:14px"><x-icon name="plus" :size="14" />Add service</button>
            </form>
        </section>

        {{-- Portfolio (PortfolioItem): best 3–5 Reels --}}
        <section class="glass panel" id="portfolio" style="margin-top:16px">
            <div class="sec-title"><h3>Portfolio</h3><span class="xs mute">Your best 3–5 Reels · {{ $profile->portfolioItems->count() }}/{{ \App\Support\ProfileOptions::MAX_PORTFOLIO_ITEMS }}</span></div>
            @forelse ($profile->portfolioItems as $item)
                <div class="irow">
                    <div class="thumb th tone-{{ $profile->category }}">@if ($item->thumbnail_path)<img src="{{ \App\Support\WebpImage::url($item->thumbnail_path) }}" alt="{{ $item->title }} thumbnail">@endif</div>
                    <div class="f1"><div class="b">{{ $item->title }}</div>
                        <a class="xs" style="color:var(--or-d)" href="{{ $item->media_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ \Illuminate\Support\Str::limit($item->media_url, 60) }}</a>
                        <div class="xs mute">{{ \App\Support\ProfileOptions::PLATFORMS[$item->platform] ?? '' }}@if ($item->views_at_upload) · {{ \App\Support\Money::compact((int) $item->views_at_upload) }} views (self-reported) @endif</div></div>
                    <form method="post" action="{{ route('creator.profile.portfolio.destroy', $item->id) }}">@csrf @method('DELETE')<button class="btn gh sm" type="submit" aria-label="Remove {{ $item->title }}"><x-icon name="trash-2" :size="14" />Remove</button></form>
                </div>
            @empty
                <p class="mute sm" style="padding:10px 0">No Reels yet. Add links to your best work.</p>
            @endforelse
            @if ($profile->portfolioItems->count() < \App\Support\ProfileOptions::MAX_PORTFOLIO_ITEMS)
                <form method="post" action="{{ route('creator.profile.portfolio.store') }}" enctype="multipart/form-data" style="border-top:1px solid var(--line);margin-top:6px" novalidate>
                    @csrf
                    <div class="fgrid">
                        <div class="fld"><label for="pf-title">Title</label><input class="inp" id="pf-title" name="title" maxlength="120" value="{{ old('title') }}">
                            @error('title', 'portfolio')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label for="pf-platform">Platform</label>
                            <select class="inp" id="pf-platform" name="platform">@foreach (\App\Support\ProfileOptions::PLATFORMS as $k => $l)<option value="{{ $k }}" @selected(old('platform') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div class="fld span2"><label for="pf-url">Link to the Reel</label><input class="inp" id="pf-url" type="url" name="media_url" placeholder="https://" maxlength="500" value="{{ old('media_url') }}">
                            @error('media_url', 'portfolio')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label for="pf-views">Views</label><input class="inp" id="pf-views" type="number" min="0" name="views" value="{{ old('views') }}"></div>
                        <div class="fld"><label for="pf-thumb">Thumbnail</label><input class="inp" id="pf-thumb" type="file" name="thumbnail" accept="image/jpeg,image/png,image/webp" style="padding-top:9px">
                            @error('thumbnail', 'portfolio')<div class="ferr">{{ $message }}</div>@enderror</div>
                    </div>
                    <button class="btn dk sm" type="submit" style="margin-top:14px"><x-icon name="plus" :size="14" />Add Reel</button>
                </form>
            @endif
        </section>

        {{-- Availability (CreatorAvailability) --}}
        <section class="glass panel" id="availability" style="margin-top:16px">
            <div class="sec-title"><h3>Availability</h3><span class="xs mute">Days you can or cannot take work</span></div>
            @if ($profile->availability->isNotEmpty())
                <div class="cal" style="margin-top:10px">
                    @foreach ($profile->availability as $day)
                        <form method="post" action="{{ route('creator.profile.availability.destroy', $day->id) }}" style="margin:0">@csrf @method('DELETE')
                            <button type="submit" title="{{ \App\Support\ProfileOptions::AVAILABILITY_STATUSES[$day->status] ?? $day->status }}{{ $day->note ? ': '.$day->note : '' }} (click to clear)" style="border:0;background:none;padding:0"><span class="{{ $day->status }}"><b>{{ $day->date->format('j') }}</b> {{ $day->date->format('M') }}</span></button>
                        </form>
                    @endforeach
                </div>
            @else
                <p class="mute sm" style="padding:10px 0">No dates set. Brands see you as {{ $profile->available_for_work ? 'available' : 'not taking work' }}.</p>
            @endif
            <form method="post" action="{{ route('creator.profile.availability.store') }}" style="border-top:1px solid var(--line);margin-top:12px" novalidate>
                @csrf
                <div class="fgrid">
                    <div class="fld"><label for="av-from">From</label><input class="inp" id="av-from" type="text" name="from" inputmode="numeric" placeholder="YYYY-MM-DD" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" maxlength="10" value="{{ old('from') }}">
                        <div class="xs mute" style="margin-top:6px">Type the date as YYYY-MM-DD, today or later. Native date pickers split what you type across month/day/year segments, so a typed date can land in the wrong segment.</div>
                        @error('from', 'availability')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label for="av-to">To (optional)</label><input class="inp" id="av-to" type="text" name="to" inputmode="numeric" placeholder="YYYY-MM-DD" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" maxlength="10" value="{{ old('to') }}">
                        <div class="xs mute" style="margin-top:6px">Format: YYYY-MM-DD.</div>
                        @error('to', 'availability')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label for="av-status">Status</label>
                        <select class="inp" id="av-status" name="status">@foreach (\App\Support\ProfileOptions::AVAILABILITY_STATUSES as $k => $l)<option value="{{ $k }}" @selected(old('status') === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="fld"><label for="av-note">Note (optional)</label><input class="inp" id="av-note" name="note" maxlength="255" placeholder="Travelling" value="{{ old('note') }}"></div>
                </div>
                <button class="btn dk sm" type="submit" style="margin-top:14px"><x-icon name="calendar" :size="14" />Set dates</button>
            </form>
        </section>
    @endif
</x-app-shell>
