<x-layouts.base title="Reset password">
<div class="auth">
    <div class="glass auth-card">
        <x-logo />
        <h1>Reset your password</h1>
        <p class="mute">Choose a new password for your account.</p>
        <form method="post" action="{{ route('password.update') }}" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="fld">
                <label for="email">Email</label>
                <input class="inp" id="email" type="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" placeholder="you@example.com" required autofocus>
                @error('email')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="password">New password</label>
                <input class="inp" id="password" type="password" name="password" autocomplete="new-password" required>
                @error('password')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="password_confirmation">Confirm new password</label>
                <input class="inp" id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required>
            </div>
            <button class="btn or full" type="submit" style="margin-top:20px">Reset password</button>
        </form>
        <p class="auth-foot">Remembered it? <a href="{{ route('login') }}">Back to log in</a></p>
    </div>
</div>
</x-layouts.base>
