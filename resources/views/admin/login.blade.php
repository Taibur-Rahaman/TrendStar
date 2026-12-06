<x-layouts.base title="Admin sign in">
<div class="auth">
    <div class="glass auth-card">
        <div class="row gap10"><x-logo /><span class="pill" style="background:#0E0E12;color:#fff"><x-icon name="shield" :size="14" />Admin</span></div>
        <h1>Admin console</h1>
        <p class="mute">Staff only. Marketplace accounts cannot sign in here.</p>
        <form method="post" action="{{ route('admin.login') }}" novalidate>
            @csrf
            <div class="fld"><label for="email">Email</label>
                <input class="inp" id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                @error('email')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="password">Password</label>
                <input class="inp" id="password" type="password" name="password" autocomplete="current-password" required></div>
            <button class="btn dk full" type="submit" style="margin-top:20px">Sign in</button>
        </form>
    </div>
</div>
</x-layouts.base>
