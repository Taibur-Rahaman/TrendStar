<x-layouts.base title="Reviews">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Review moderation</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />
    <div class="glass panel" style="margin-top:16px">
        @forelse ($reviews as $review)
            <div style="padding:14px 0;border-top:1px solid var(--line)">
                <span class="row sb"><span class="b">{{ $review->reviewer->name ?? '—' }} → {{ $review->reviewee->name ?? '—' }} · {{ $review->rating }}/5</span>
                @if ($review->is_removed_by_admin)<span class="pill bad">Removed</span>@elseif ($review->is_visible)<span class="pill ok">Visible</span>@else<span class="pill gr">Hidden</span>@endif</span>
                <p class="sm mute" style="margin-top:6px">Deal: {{ $review->deal->reference ?? '—' }} · {{ $review->created_at->format('d M Y') }}</p>
                @if ($review->body)<p style="margin-top:8px">{{ $review->body }}</p>@endif
                @unless ($review->is_removed_by_admin)
                    <form method="post" action="{{ route('admin.reviews.destroy', $review) }}" style="margin-top:10px">
                        @csrf @method('DELETE')
                        <button class="btn gh sm" type="submit">Remove as fake</button>
                    </form>
                @endunless
            </div>
        @empty
            <p class="mute" style="padding:16px 0">No reviews.</p>
        @endforelse
        <div style="margin-top:16px">{{ $reviews->links() }}</div>
    </div>
</div>
</x-layouts.base>
