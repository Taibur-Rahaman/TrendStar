<x-app-shell title="Deal chat">
    <div class="glass panel" style="padding:28px">
        <h1 style="font-size:22px">Chat — {{ $deal->title }}</h1>
        <p class="mute">{{ $deal->brand->name }} · {{ $deal->creator->name }}. Phone numbers and external links are blocked. Price numbers are allowed.</p>
        <div style="margin-top:16px">
            @forelse ($conversation->messages->sortBy('created_at') as $message)
                <div style="padding:10px 0;border-top:1px solid var(--line)">
                    @php
                        // sent_as is the side recorded at send time. Brand-side
                        // messages show the deal brand's name + Brand pill,
                        // creator-side the deal creator's name + Creator pill.
                        // Pre-fix rows (sent_as NULL) keep the bare account
                        // name with no pill — never mislabelled on a guess.
                        $side = $message->sent_as === 'brand' ? 'Brand' : ($message->sent_as === 'creator' ? 'Creator' : null);
                        $sideName = $message->sent_as === 'brand' ? $deal->brand->name : ($message->sent_as === 'creator' ? $deal->creator->name : $message->user->name);
                    @endphp
                    <strong>{{ $sideName }}</strong>@if ($side) <span class="pill gr">{{ $side }}</span>@endif <span class="xs mute">{{ $message->created_at->diffForHumans() }}</span>
                    <p>{{ $message->body }}</p>
                    @if (auth()->id() !== $message->user_id)
                        <form method="post" action="{{ route('deals.chat.report', [$conversation, $message]) }}" style="display:inline">@csrf
                            <div class="row gap8"><input class="inp" name="reason" type="text" maxlength="500" placeholder="Reason for report" required style="max-width:280px"><button class="btn gh" type="submit">Report message</button></div>
                        </form>
                    @endif
                </div>
            @empty
                <p class="mute">No messages yet.</p>
            @endforelse
        </div>
        <form method="post" action="{{ route('deals.chat.messages', $conversation) }}" style="margin-top:18px">
            @csrf
            <div class="fld"><label for="body">Message</label>
                <textarea class="inp" id="body" name="body" maxlength="5000" required>{{ old('body') }}</textarea>
                @error('body')<div class="ferr">{{ $message }}</div>@enderror</div>
            <button class="btn or" type="submit">Send</button>
        </form>
    </div>
</x-app-shell>
