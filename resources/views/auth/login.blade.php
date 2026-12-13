<x-layouts.base title="Log in">
<div class="auth">
    <div class="glass auth-card">
        <x-logo />
        <h1>Welcome back</h1>
        <p class="mute">Log in with your email or phone number.</p>
        <x-flash />
        <form method="post" action="{{ route('login') }}" novalidate>
            @csrf
            <div class="fld">
                <label for="login">Email or phone</label>
                <input class="inp" id="login" name="login" value="{{ old('login') }}" autocomplete="username" placeholder="you@brand.com or 01712345678" required autofocus>
                @error('login')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="password">Password</label>
                <input class="inp" id="password" type="password" name="password" autocomplete="current-password" required>
                @error('password')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
            <button class="btn or full" type="submit" style="margin-top:20px">Log in</button>
        </form>
        <p class="auth-foot">New to TrendStar? <a href="{{ route('register') }}">Create an account</a></p>
        <p class="auth-foot">Forgot your password? <a href="{{ route('password.request') }}">Reset it</a></p>
    </div>
</div>
</x-layouts.base>
