<x-admin-page :title="'User '.$user->id" label="Admin · Accounts" :heading="$user->name">
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));margin-top:16px;align-items:start">
        <div class="glass panel">
            <h3>Account</h3>
            @foreach ([
                'User ID' => $user->id,
                'Email' => $user->email ?? '—',
                'Phone' => $user->phone ?? '—',
                'Active mode' => $user->active_mode?->value ?? '—',
                'Creator profile' => $user->creatorProfile ? ($user->creatorProfile->display_name ?? 'Yes') : 'None',
                'Brand profile' => $user->brandProfile ? ($user->brandProfile->company_name ?? 'Yes') : 'None',
                'Joined' => $user->created_at?->format('d M Y, H:i'),
            ] as $label => $value)
                <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line);gap:12px"><span class="mute">{{ $label }}</span><span class="sm b" style="text-align:right;word-break:break-word">{{ $value }}</span></div>
            @endforeach
        </div>

        <div class="glass panel">
            <div class="row sb"><h3>Standing</h3>@include('admin.users._standing', ['u' => $user])</div>
            @if ($user->standing())
                <p class="sm" style="margin-top:10px">Reason: {{ $user->moderation_reason }}</p>
                <form method="post" action="{{ route('admin.users.lift', $user) }}" style="margin-top:14px">
                    @csrf
                    <div class="fld"><label for="lift_reason">Reason for restoring</label><input class="inp" id="lift_reason" name="reason" required minlength="3" maxlength="500"></div>
                    <button class="btn gh" type="submit" style="margin-top:12px"><x-icon name="check" :size="14" />Restore to normal</button>
                </form>
            @endif
            <form method="post" action="{{ route('admin.users.moderate', $user) }}" style="margin-top:14px">
                @csrf
                <div class="fld">
                    <label for="action">Action</label>
                    <select class="inp" id="action" name="action" required>
                        <option value="hold">Hold: may sign in and look, cannot post, apply, hire or get payouts</option>
                        <option value="suspend">Suspend: sign-in blocked for a number of days</option>
                        <option value="ban">Ban: sign-in blocked until restored</option>
                    </select>
                </div>
                <div class="fld"><label for="days">Days (suspend only, 1 to 365)</label><input class="inp" id="days" name="days" type="number" min="1" max="365" inputmode="numeric"></div>
                <div class="fld"><label for="reason">Reason</label><input class="inp" id="reason" name="reason" required minlength="3" maxlength="500"></div>
                <button class="btn or" type="submit" style="margin-top:14px"><x-icon name="shield" :size="14" />Apply</button>
            </form>
        </div>
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>Recent deals</h3>
        <table style="margin-top:10px">
            <thead><tr><th>Reference</th><th>Title</th><th>Side</th><th>Amount</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($deals as $deal)
                <tr>
                    <td class="mono">{{ $deal->reference }}</td>
                    <td>{{ $deal->title }}</td>
                    <td class="sm">{{ (int) $deal->brand_user_id === $user->id ? 'Brand' : 'Creator' }}</td>
                    <td class="mono sm">{{ \App\Support\Money::format((int) $deal->amount_minor, $deal->currency) }}</td>
                    <td><span class="pill blue">{{ $deal->status }}</span></td>
                    <td><a class="btn gh sm" href="{{ route('admin.deals.show', $deal) }}">Controls</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="mute">No deals.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.partials.history', ['history' => $history])
</x-admin-page>
