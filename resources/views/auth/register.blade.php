<x-layouts.base title="Create your account">
<div class="auth">
    <div class="glass auth-card" style="max-width:480px">
        <x-logo />
        <h1>Create your account</h1>
        <p class="mute">One account works both ways. You can switch between Creator and Brand any time.</p>
        <form method="post" action="{{ route('register') }}" novalidate>
            @csrf
            @php $selected = old('intent', $intent->value); @endphp
            <div class="fld">
                <span class="lbl" style="display:block;margin-bottom:6px;font-weight:550;color:var(--ink2)">What do you want to do first?</span>
                <div class="intent">
                    <label><input type="radio" name="intent" value="creator" @checked($selected === 'creator')><x-icon name="video" :size="20" /><b>Work as a creator</b>Get hired for Reels, videos and posts</label>
                    <label><input type="radio" name="intent" value="brand" @checked($selected === 'brand')><x-icon name="briefcase" :size="20" /><b>Hire as a brand</b>Book creators and post campaigns</label>
                </div>
                @error('intent')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="name">Full name</label>
                <input class="inp" id="name" name="name" value="{{ old('name') }}" autocomplete="name" required>
                @error('name')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="email">Email</label>
                <input class="inp" id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" placeholder="you@example.com">
                @error('email')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="or-line">or</div>
            <div class="fld" style="margin-top:8px">
                <label for="phone">Mobile number</label>
                <input class="inp" id="phone" type="tel" name="phone" value="{{ old('phone') }}" autocomplete="tel" placeholder="01712345678">
                @error('phone')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="password">Password</label>
                <input class="inp" id="password" type="password" name="password" autocomplete="new-password" required>
                <div class="xs mute" style="margin-top:6px">At least 8 characters, with letters and numbers.</div>
                @error('password')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="password_confirmation">Confirm password</label>
                <input class="inp" id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required>
            </div>
            <button class="btn or full" type="submit" style="margin-top:22px">Create account</button>
        </form>
        <p class="auth-foot">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
    </div>
</div>
</x-layouts.base>
