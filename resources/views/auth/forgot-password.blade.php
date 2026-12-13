<x-layouts.base title="Forgot password">
<div class="auth">
    <div class="glass auth-card">
        <x-logo />
        <h1>Forgot your password?</h1>
        <p class="mute">Enter the email on your account and we will send you a link to reset it.</p>
        <x-flash />
        <form method="post" action="{{ route('password.email') }}" novalidate>
            @csrf
            <div class="fld">
                <label for="email">Email</label>
                <input class="inp" id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" placeholder="you@example.com" required autofocus>
                @error('email')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <button class="btn or full" type="submit" style="margin-top:20px">Email reset link</button>
        </form>
        <p class="auth-foot">Remembered it? <a href="{{ route('login') }}">Back to log in</a></p>
    </div>
</div>
</x-layouts.base>
