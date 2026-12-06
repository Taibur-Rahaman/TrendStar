<x-layouts.base :title="$listing->title">
<x-guest-topbar />
<x-flash />
<div class="wrap" style="max-width:900px;padding-top:28px;padding-bottom:48px">
    <div class="glass panel" style="padding:28px">
        <div class="row gap10">
            <x-avatar :initials="$listing->creator->creatorProfile?->initials() ?? $listing->creator->initials()" :seed="$listing->creator_user_id" size="lg" />
            <div><div class="b">{{ $listing->creator->creatorProfile?->display_name ?? $listing->creator->name }}</div><div class="xs mute">{{ config('trendstar.categories')[$listing->niche] ?? $listing->niche }}@if ($listing->duration_seconds) · {{ gmdate('i:s', (int) $listing->duration_seconds) }}@endif · Listed {{ $listing->created_at->diffForHumans() }}</div></div>
        </div>
        <h1 style="font-size:28px;margin:18px 0 10px">{{ $listing->title }}</h1>
        @if ($listing->description)<p style="color:var(--ink2);line-height:1.6">{{ $listing->description }}</p>@endif
        <div class="kv">
            <div><div class="lbl">Non-exclusive licence</div><div class="v">{{ \App\Support\Money::format((int) $listing->nonexclusive_price_minor, $listing->currency) }}</div></div>
            <div><div class="lbl">Exclusive licence</div><div class="v">@if ($listing->hasExclusivePrice()){{ \App\Support\Money::format((int) $listing->exclusive_price_minor, $listing->currency) }}@else Not offered @endif</div></div>
            <div><div class="lbl">Status</div><div class="v">{{ $listing->isSold() ? 'Sold exclusively' : 'Available' }}</div></div>
        </div>
    </div>

    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>Buy this video</h3>
        @guest
            <p class="mute" style="margin:8px 0 14px">Log in to buy a licence.</p>
            <a class="btn or" href="{{ route('login') }}">Log in to buy</a>
        @else
            @if (! $canBuy)
                <div class="lockbox" style="margin-top:12px"><x-icon name="info" :size="16" />{{ $buyDenial }}</div>
            @else
                @error('buy')<div class="ferr">{{ $message }}</div>@enderror
                <form method="post" action="{{ route('ugc.buy', $listing) }}" style="margin-top:12px">@csrf
                    <div class="fld"><label for="license_type">Licence</label>
                        <select class="inp" id="license_type" name="license_type">
                            <option value="non_exclusive">Non-exclusive — {{ \App\Support\Money::format((int) $listing->nonexclusive_price_minor, $listing->currency) }}</option>
                            @if ($listing->hasExclusivePrice())<option value="exclusive">Exclusive — {{ \App\Support\Money::format((int) $listing->exclusive_price_minor, $listing->currency) }} (sold once, listing closes)</option>@endif
                        </select></div>
                    <button class="btn or" type="submit">Buy now</button>
                </form>
                <p class="xs mute" style="margin-top:10px">The file is delivered at once. Payout to the creator releases 7 days after purchase.</p>
            @endif
        @endguest
    </div>
</div>
</x-layouts.base>
