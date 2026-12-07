@props(['creator'])
@php
    $ratio = '4/5';
    $platformIcons = ['instagram' => 'instagram', 'facebook' => 'facebook', 'youtube' => 'youtube', 'tiktok' => 'tiktok'];
@endphp
<article class="ccard">
    <div class="th tone-{{ $creator->category }}" style="aspect-ratio:{{ $ratio }}">
        @if ($creator->photo_path)
            <img src="{{ \Illuminate\Support\Facades\Storage::url($creator->photo_path) }}" alt="{{ $creator->display_name }} portfolio" loading="lazy">
        @endif
        <div class="shade"></div>
        <div class="tl">
            @if ($creator->isFeaturedProfile())
                <span class="pill or">Featured</span>
            @endif
            @if ($creator->is_available)
                <span class="pill ok"><span class="d"></span>Available</span>
            @elseif ($creator->booked_until)
                <span class="pill gr" style="background:rgba(255,255,255,.85)">Booked till {{ $creator->booked_until->format('M j') }}</span>
            @endif
        </div>
        <div class="plat">
            @foreach (array_slice($creator->platforms ?? [], 0, 3) as $p)
                @isset($platformIcons[$p])<span title="{{ ucfirst($p) }}"><x-icon :name="$platformIcons[$p]" :size="12" /></span>@endisset
            @endforeach
        </div>
        @if ($creator->sample_duration)<span class="dur">{{ $creator->sample_duration }}</span>@endif
    </div>
    <div class="meta">
        <div class="row gap10">
            <x-avatar :initials="$creator->initials()" :seed="$creator->id" />
            <div class="f1">
                <div class="nm">{{ $creator->display_name }}@if ($creator->isVerified())<x-icon name="badge-check" :size="14" />@endif</div>
                <div class="xs mute">{{ $creator->niche_label }}@if ($creator->city) · {{ $creator->city }}@endif</div>
            </div>
        </div>
        <div class="stats">
            <span><b>{{ \App\Support\Money::compact((int) $creator->effectiveAvgViews()) }}</b> avg views</span>
            <span><b>{{ rtrim(rtrim(number_format((float) $creator->engagement_rate, 1), '0'), '.') }}%</b> eng.</span>
            <span class="row gap4"><x-icon name="star" :size="14" /><b>{{ number_format((float) $creator->rating, 1) }}</b></span>
        </div>
        <div class="price">
            <span class="sm mute">From <b style="color:var(--ink);font-size:14px">{{ \App\Support\Money::format((int) $creator->starting_rate_minor, $creator->currency) }}</b></span>
            <a class="sm" style="color:var(--or-d);font-weight:550" href="{{ route('creators.show', $creator) }}">View rate card</a>
        </div>
    </div>
</article>
