<x-app-shell title="Add a note">
    <div class="hd">
        <div>
            <div class="lbl">Notes</div>
            <h1 style="margin-top:4px">Tell us about a brand you brought in</h1>
        </div>
    </div>

    <div class="glass panel" style="max-width:560px">
        <form method="post" action="{{ route('referral.claims.store') }}">
            @csrf
            <label class="lbl" for="brand_profile_id">Brand</label>
            <input class="input" type="number" name="brand_profile_id" id="brand_profile_id" value="{{ $brand?->id }}" required>
            @if ($brand)
                <p class="xs mute" style="margin-top:4px">{{ $brand->company_name }}</p>
            @endif
            @error('brand_profile_id')<p class="xs" style="color:#c0392b">{{ $message }}</p>@enderror

            <label class="lbl" for="claimant_name" style="margin-top:16px">Your full name</label>
            <input class="input" type="text" name="claimant_name" id="claimant_name" value="{{ old('claimant_name', auth()->user()->name) }}" required>
            @error('claimant_name')<p class="xs" style="color:#c0392b">{{ $message }}</p>@enderror

            <label class="lbl" for="claimant_phone" style="margin-top:16px">Your phone (optional)</label>
            <input class="input" type="tel" name="claimant_phone" id="claimant_phone" value="{{ old('claimant_phone') }}">
            <p class="xs mute" style="margin-top:4px">A phone number makes the check faster. It is stored scrambled, never shown.</p>
            @error('claimant_phone')<p class="xs" style="color:#c0392b">{{ $message }}</p>@enderror

            <button class="btn or" type="submit" style="margin-top:20px">Send note</button>
        </form>
    </div>
</x-app-shell>
