<x-app-shell title="Where did you hear about us?">
    <div class="hd">
        <div>
            <div class="lbl">Quick question</div>
            <h1 style="margin-top:4px">Where did you hear about us?</h1>
        </div>
    </div>

    <div class="glass panel" style="max-width:560px">
        <p class="mute">One quick answer helps us understand how people find TrendStar. Your answer is kept private and is never shown to anyone else.</p>
        <form method="post" action="{{ route('referral.source.store') }}" style="margin-top:16px">
            @csrf
            <input type="hidden" name="context" value="{{ $context }}">
            @if ($otherUserId)<input type="hidden" name="other_user_id" value="{{ $otherUserId }}">@endif
            @if ($dealId)<input type="hidden" name="deal_id" value="{{ $dealId }}">@endif
            @if ($next)<input type="hidden" name="next" value="{{ $next }}">@endif

            <label class="lbl" for="source">How did you hear about us?</label>
            <select class="input" name="source" id="source" required>
                <option value="">Choose one</option>
                <option value="friend" @selected(old('source') === 'friend')>A friend told me</option>
                <option value="facebook" @selected(old('source') === 'facebook')>Facebook</option>
                <option value="instagram" @selected(old('source') === 'instagram')>Instagram</option>
                <option value="google" @selected(old('source') === 'google')>Google search</option>
                <option value="youtube" @selected(old('source') === 'youtube')>YouTube</option>
                <option value="other" @selected(old('source') === 'other')>Somewhere else</option>
            </select>
            @error('source')<p class="xs" style="color:#c0392b">{{ $message }}</p>@enderror

            <div style="margin-top:16px">
                <label class="lbl" for="friend_name">Friend’s name (if a friend told you)</label>
                <input class="input" type="text" name="friend_name" id="friend_name" value="{{ old('friend_name') }}">
                @error('friend_name')<p class="xs" style="color:#c0392b">{{ $message }}</p>@enderror
            </div>

            <div style="margin-top:16px">
                <label class="lbl" for="friend_phone">Friend’s phone (if you know it)</label>
                <input class="input" type="tel" name="friend_phone" id="friend_phone" value="{{ old('friend_phone') }}">
                <p class="xs mute" style="margin-top:4px">Stored scrambled, never shown.</p>
                @error('friend_phone')<p class="xs" style="color:#c0392b">{{ $message }}</p>@enderror
            </div>

            <button class="btn or" type="submit" style="margin-top:20px">Save answer</button>
        </form>
    </div>
</x-app-shell>
