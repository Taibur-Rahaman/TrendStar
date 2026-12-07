<x-admin-page title="Admins" label="Admin · Staff accounts">
    <div class="glass panel" style="margin-top:16px">
        <h3>Admin accounts</h3>
        @unless ($canManage)
            <p class="sm mute" style="margin-top:6px">Only a super admin can add, disable or reset other admins.</p>
        @endunless
        <table style="margin-top:10px">
            <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>State</th>@if ($canManage)<th>Actions</th>@endif</tr></thead>
            <tbody>
            @foreach ($admins as $a)
                <tr>
                    <td class="mono">{{ $a->id }}</td>
                    <td class="b">{{ $a->name }}</td>
                    <td class="sm">{{ $a->email }}</td>
                    <td>{!! $a->is_super ? '<span class="pill or">Super admin</span>' : '<span class="pill gr">Admin</span>' !!}</td>
                    <td>{!! $a->trashed() ? '<span class="pill bad">Disabled</span>' : '<span class="pill ok">Active</span>' !!}</td>
                    @if ($canManage)
                        <td>
                            @if ($a->id !== $me->id)
                                <details>
                                    <summary class="btn gh sm" style="list-style:none">Manage</summary>
                                    <div style="padding:10px 0;min-width:260px;white-space:normal">
                                        @if ($a->trashed())
                                            <form method="post" action="{{ route('admin.admins.enable', $a->id) }}" class="row" style="gap:6px;flex-wrap:wrap">
                                                @csrf
                                                <input class="inp" name="reason" placeholder="Reason" required minlength="3" aria-label="Reason to re-enable">
                                                <button class="btn gh sm" type="submit">Re-enable</button>
                                            </form>
                                        @else
                                            <form method="post" action="{{ route('admin.admins.disable', $a->id) }}" class="row" style="gap:6px;flex-wrap:wrap">
                                                @csrf
                                                <input class="inp" name="reason" placeholder="Reason" required minlength="3" aria-label="Reason to disable">
                                                <button class="btn gh sm" type="submit">Disable</button>
                                            </form>
                                            <form method="post" action="{{ route('admin.admins.password', $a->id) }}" style="margin-top:10px">
                                                @csrf
                                                <input class="inp" type="password" name="password" placeholder="New password (12+ characters)" required minlength="12" autocomplete="new-password" aria-label="New password">
                                                <input class="inp" type="password" name="password_confirmation" placeholder="Repeat password" required minlength="12" autocomplete="new-password" style="margin-top:6px" aria-label="Repeat password">
                                                <button class="btn gh sm" type="submit" style="margin-top:6px">Reset password</button>
                                            </form>
                                        @endif
                                    </div>
                                </details>
                            @else
                                <span class="xs mute">You</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));margin-top:16px;align-items:start">
        @if ($canManage)
            <div class="glass panel">
                <h3>Add an admin</h3>
                <form method="post" action="{{ route('admin.admins.store') }}">
                    @csrf
                    <div class="fld"><label for="name">Name</label><input class="inp" id="name" name="name" value="{{ old('name') }}" required maxlength="120"></div>
                    <div class="fld"><label for="email">Email</label><input class="inp" id="email" name="email" type="email" value="{{ old('email') }}" required></div>
                    <div class="fld"><label for="password">Password (12+ characters)</label><input class="inp" id="password" name="password" type="password" required minlength="12" autocomplete="new-password"></div>
                    <label class="row check sm" style="gap:8px;margin-top:12px"><input type="checkbox" name="is_super" value="1">Super admin (can manage admins)</label>
                    <button class="btn or" type="submit" style="margin-top:12px"><x-icon name="user-plus" :size="14" />Create admin</button>
                </form>
            </div>
        @endif
        <div class="glass panel">
            <h3>Change your password</h3>
            <form method="post" action="{{ route('admin.account.password') }}">
                @csrf
                <div class="fld"><label for="current_password">Current password</label><input class="inp" id="current_password" name="current_password" type="password" required autocomplete="current-password"></div>
                <div class="fld"><label for="new_password">New password (12+ characters)</label><input class="inp" id="new_password" name="password" type="password" required minlength="12" autocomplete="new-password"></div>
                <div class="fld"><label for="new_password_confirmation">Repeat new password</label><input class="inp" id="new_password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password"></div>
                <button class="btn gh" type="submit" style="margin-top:12px"><x-icon name="key-round" :size="14" />Change password</button>
            </form>
        </div>
    </div>
</x-admin-page>
