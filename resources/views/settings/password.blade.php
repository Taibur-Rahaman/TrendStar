<x-app-shell title="Change password" active="Settings">
    <div class="hd"><div><div class="lbl">Account</div><h1 style="margin-top:4px">Change password</h1></div></div>

    <section class="glass panel" id="password">
        <h3>Password</h3>
        <p class="mute sm" style="margin-top:6px">Choose a new password for your account. At least 8 characters, with letters and numbers. Changing it signs out your other sessions.</p>
        <form method="post" action="{{ route('settings.password.update') }}" novalidate style="margin-top:14px">
            @csrf @method('PUT')
            <div class="fld">
                <label for="current_password">Current password</label>
                <input class="inp" id="current_password" type="password" name="current_password" autocomplete="current-password" required autofocus>
                @error('current_password')<div class="ferr">{{ $message }}</div>@enderror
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
            <div class="row gap8" style="margin-top:20px">
                <button class="btn or" type="submit">Change password</button>
                <a class="btn gh" href="{{ route('settings.index') }}">Back to settings</a>
            </div>
        </form>
    </section>
</x-app-shell>
