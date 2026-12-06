<x-layouts.base title="Commission rules">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Commission rules</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />
    <div class="glass panel" style="margin-top:16px;max-width:560px">
        <h3>Locked money rules — display only</h3>
        @foreach ($rules as $label => $value)
            <div class="row sb" style="padding:11px 0;border-top:1px solid var(--line);margin-top:6px"><span class="mute">{{ $label }}</span><span class="mono sm b">{{ $value }}</span></div>
        @endforeach
        <p class="xs mute" style="margin-top:12px">These values are locked. They cannot be changed from this screen.</p>
    </div>
    <div class="glass panel" style="margin-top:16px;max-width:560px">
        <h3>Contact settings</h3>
        <form method="post" action="{{ route('admin.settings.commission.update') }}" novalidate>
            @csrf @method('PATCH')
            <div class="fld">
                <label for="admin_contact_email">Admin contact email</label>
                <input class="inp" id="admin_contact_email" name="admin_contact_email" type="email" value="{{ old('admin_contact_email', $editable['admin_contact_email'] ?? '') }}">
                @error('admin_contact_email')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="verification_note">Verification note (shown to creators)</label>
                <textarea class="inp" id="verification_note" name="verification_note">{{ old('verification_note', $editable['verification_note'] ?? '') }}</textarea>
                @error('verification_note')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            @error('locked')<div class="ferr">{{ $message }}</div>@enderror
            <button class="btn or" type="submit" style="margin-top:20px">Save settings</button>
        </form>
    </div>
</div>
</x-layouts.base>
