<x-app-shell title="Messages" active="Messages">
    <div class="hd"><div><div class="lbl">Inbox</div><h1 style="margin-top:4px">Messages</h1></div></div>
    <div class="glass panel">
        @forelse ($conversations as $conversation)
            @php
                $other = $conversation->brand_user_id === $userId ? $conversation->creatorUser : $conversation->brandUser;
                $role = $conversation->brand_user_id === $userId ? 'Creator' : 'Brand';
            @endphp
            <a class="irow" href="{{ route('deals.chat', $conversation) }}" style="{{ $loop->first ? 'border-top:0' : '' }}">
                <x-avatar :initials="$other?->initials() ?? '?'" :seed="$other?->id ?? 0" />
                <div class="f1">
                    <div class="row gap8"><span class="b">{{ $other?->name ?? 'Account removed' }}</span><span class="pill gr">{{ $role }}</span></div>
                    <div class="xs mute">{{ $conversation->deal?->title ?? 'Conversation' }}@if ($conversation->deal?->reference) · {{ $conversation->deal->reference }}@endif · {{ $conversation->messages_count }} {{ \Illuminate\Support\Str::plural('message', $conversation->messages_count) }}</div>
                </div>
                <span class="xs mute">{{ $conversation->last_message_at?->diffForHumans() ?? 'No messages yet' }}</span>
                <x-icon name="chevron-right" :size="16" />
            </a>
        @empty
            <div class="empty">No conversations yet. A chat opens with each deal once a brand hires a creator.</div>
        @endforelse
    </div>
    @if ($conversations->hasPages())<div class="pagin">{{ $conversations->links() }}</div>@endif
</x-app-shell>
