<div>
    <div class="h-sec">
        <div class="row gap16">
            <h2>{{ $full ? 'Discover creators' : 'Top creators this week' }}</h2>
            <div class="tabs" role="tablist">
                @foreach ($sorts as $key => $label)
                    <button type="button" role="tab" wire:click="setSort('{{ $key }}')" aria-selected="{{ $sort === $key ? 'true' : 'false' }}"
                        style="border:0;background:{{ $sort === $key ? 'rgba(15,15,20,.06)' : 'transparent' }};color:{{ $sort === $key ? 'var(--ink)' : 'var(--mute)' }};font-size:13px;padding:6px 10px;border-radius:8px;font-weight:500">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        @unless ($full)
            <a class="lnk" href="{{ route('creators.index') }}">See all {{ number_format($total) }} creators <x-icon name="chevron-right" :size="14" /></a>
        @endunless
    </div>

    @if ($full)
        <div class="row gap10" style="margin-bottom:18px;flex-wrap:wrap">
            <label class="search filter-search" style="width:360px;height:38px"><span class="q"><x-icon name="search" :size="16" />
                <span class="sr">Search creators</span><input type="search" wire:model.live.debounce.350ms="q" placeholder="Name, niche or city"></span></label>
            <button type="button" class="chip {{ $category === '' ? 'on' : '' }}" style="border:0" wire:click="setCategory('')">All</button>
            @foreach (config('trendstar.categories') as $key => $label)
                <button type="button" class="chip {{ $category === $key ? 'on' : '' }}" style="border:0" wire:click="setCategory('{{ $key }}')">{{ $label }}</button>
            @endforeach
        </div>
    @endif

    <div wire:loading.class="loading" class="grid grid5" style="grid-template-columns:repeat(5,1fr);gap:20px">
        @forelse ($creators as $creator)
            <x-creator-card :creator="$creator" wire:key="creator-{{ $creator->id }}" />
        @empty
            <div class="empty" style="grid-column:1/-1">No creators match yet. Try another niche.</div>
        @endforelse
    </div>

    @if ($full && $creators->total() > 0 && $creators->total() < 5)
        <p class="sm mute" style="margin-top:16px">Only {{ number_format($creators->total()) }} {{ $creators->total() === 1 ? 'creator' : 'creators' }} so far — new creators appear here as they join.</p>
    @endif

    @if ($full && $creators->hasPages())
        <nav class="pagin row gap8" aria-label="Pagination" style="align-items:center">
            <button type="button" class="btn gh sm" wire:click="previousPage" @disabled($creators->onFirstPage())>Previous</button>
            <span class="sm mute">Page {{ $creators->currentPage() }} of {{ $creators->lastPage() }}</span>
            <button type="button" class="btn gh sm" wire:click="nextPage" @disabled(! $creators->hasMorePages())>Next</button>
        </nav>
    @endif
</div>
