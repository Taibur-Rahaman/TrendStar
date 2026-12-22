<x-admin-page title="Subscriptions" label="Admin · Subscriptions">
    <div class="glass panel" style="margin-top:16px;max-width:720px">
        <h3>Grant a subscription</h3>
        <p class="sm mute" style="margin-top:6px">A grant is free: no charge is made and it ends after the months you set. Prices are edited on <a href="{{ route('admin.settings.platform.index', ['group' => 'subscriptions']) }}">Platform settings</a>.</p>
        <form method="post" action="{{ route('admin.subscriptions.grant') }}" class="grid" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-top:12px;align-items:end">
            @csrf
            <div><label class="sm" for="user_id">User ID</label><input class="inp" id="user_id" name="user_id" type="number" min="1" value="{{ old('user_id') }}" required></div>
            <div><label class="sm" for="plan">Plan</label>
                <select class="inp" id="plan" name="plan">@foreach ($plans as $plan)<option value="{{ $plan->value }}">{{ $plan->label() }}</option>@endforeach</select>
            </div>
            <div><label class="sm" for="months">Months (1 to 24)</label><input class="inp" id="months" name="months" type="number" min="1" max="24" value="{{ old('months', 1) }}" required></div>
            <div><label class="sm" for="grant_reason">Reason</label><input class="inp" id="grant_reason" name="reason" value="{{ old('reason') }}" required minlength="3"></div>
            <button class="btn or" type="submit">Grant</button>
        </form>
    </div>

    {{-- E4: read-only expiry visibility. No expire/renew/extend action
         here — expiry stays with the daily trendstar:expire-subscriptions
         job; windows are on ends_at (no separate expired-at timestamp). --}}
    <div class="glass panel" style="margin-top:16px">
        <h3>Expiry visibility (read-only)</h3>
        <p class="sm mute" style="margin-top:6px">Counts and upcoming period ends only; nothing here changes a subscription. Expiry runs daily at 01:45 Asia/Dhaka (<span class="mono">trendstar:expire-subscriptions</span>).</p>

        <table style="margin-top:10px">
            <thead><tr><th>Job</th><th>Last success</th><th>Last failure</th></tr></thead>
            <tbody>
                <tr>
                    <td class="mono sm">trendstar:expire-subscriptions</td>
                    <td class="sm">{{ ($expiry['heartbeat']['last_success_at'] ?? null)?->format('d M Y H:i') ?? 'Never recorded' }}</td>
                    <td class="sm">{{ ($expiry['heartbeat']['last_failure_at'] ?? null)?->format('d M Y H:i') ?? '—' }}@if (! empty($expiry['heartbeat']['last_error'])) <span class="mute">({{ $expiry['heartbeat']['last_error'] }})</span>@endif</td>
                </tr>
            </tbody>
        </table>

        <p class="sm" style="margin-top:12px">
            By status:
            @foreach (['active', 'expired', 'cancelled', 'past_due'] as $status)
                <span class="pill {{ $status === 'active' ? 'ok' : 'gr' }}">{{ $status }}: {{ $expiry['by_status'][$status] ?? 0 }}</span>
            @endforeach
        </p>
        <p class="sm" style="margin-top:8px">
            By plan (active / total):
            @foreach ($plans as $plan)
                <span class="pill gr">{{ $plan->label() }}: {{ $expiry['active_by_plan'][$plan->value] ?? 0 }} / {{ $expiry['by_plan'][$plan->value] ?? 0 }}</span>
            @endforeach
        </p>
        <p class="sm" style="margin-top:8px">
            Expiring within 7 days: <strong>{{ $expiry['expiring_7d_count'] }}</strong> ·
            Expiring within 30 days: <strong>{{ $expiry['expiring_30d_count'] }}</strong> ·
            Ends at period end (cancel_at_period_end): <strong>{{ $expiry['cancel_at_period_end_count'] }}</strong> ·
            Recently expired (last 30 days): <strong>{{ $expiry['recently_expired_count'] }}</strong> ·
            Active but past period end (awaiting expire job): <strong>{{ $expiry['overdue_active_count'] }}</strong>
        </p>

        <h4 style="margin-top:16px">Expiring in the next 30 days (soonest 10)</h4>
        <table style="margin-top:6px">
            <thead><tr><th>ID</th><th>Account</th><th>Plan</th><th>Ends</th><th>Ends at period end?</th></tr></thead>
            <tbody>
            @forelse ($expiry['expiring'] as $sub)
                <tr>
                    <td class="mono">{{ $sub->id }}</td>
                    <td class="sm">@if ($sub->user)<a href="{{ route('admin.users.show', $sub->user) }}">{{ $sub->user->name }}</a>@else — @endif</td>
                    <td class="sm">{{ $sub->plan?->label() ?? '—' }}</td>
                    <td class="sm">{{ $sub->ends_at?->format('d M Y H:i') ?? '—' }}</td>
                    <td class="sm">{{ $sub->cancel_at_period_end ? 'Yes' : 'No' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="mute">No active subscriptions expire in the next 30 days.</td></tr>
            @endforelse
            </tbody>
        </table>

        <h4 style="margin-top:16px">Ending at period end (soonest 10)</h4>
        <table style="margin-top:6px">
            <thead><tr><th>ID</th><th>Account</th><th>Plan</th><th>Ends</th></tr></thead>
            <tbody>
            @forelse ($expiry['cancel_at_period_end'] as $sub)
                <tr>
                    <td class="mono">{{ $sub->id }}</td>
                    <td class="sm">@if ($sub->user)<a href="{{ route('admin.users.show', $sub->user) }}">{{ $sub->user->name }}</a>@else — @endif</td>
                    <td class="sm">{{ $sub->plan?->label() ?? '—' }}</td>
                    <td class="sm">{{ $sub->ends_at?->format('d M Y H:i') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="mute">No active subscriptions are set to end at period end.</td></tr>
            @endforelse
            </tbody>
        </table>

        <h4 style="margin-top:16px">Recently expired, last 30 days (latest 10)</h4>
        <p class="sm mute" style="margin-top:4px">By period end (ends_at); no separate expired-at time is stored.</p>
        <table style="margin-top:6px">
            <thead><tr><th>ID</th><th>Account</th><th>Plan</th><th>Period ended</th></tr></thead>
            <tbody>
            @forelse ($expiry['recently_expired'] as $sub)
                <tr>
                    <td class="mono">{{ $sub->id }}</td>
                    <td class="sm">@if ($sub->user)<a href="{{ route('admin.users.show', $sub->user) }}">{{ $sub->user->name }}</a>@else — @endif</td>
                    <td class="sm">{{ $sub->plan?->label() ?? '—' }}</td>
                    <td class="sm">{{ $sub->ends_at?->format('d M Y H:i') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="mute">No subscriptions expired in the last 30 days.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>All subscriptions</h3>
        <table style="margin-top:10px">
            <thead><tr><th>ID</th><th>Account</th><th>Plan</th><th>Status</th><th>Ends</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse ($subscriptions as $sub)
                <tr>
                    <td class="mono">{{ $sub->id }}</td>
                    <td class="sm">@if ($sub->user)<a href="{{ route('admin.users.show', $sub->user) }}">{{ $sub->user->name }}</a>@else — @endif</td>
                    <td class="sm">{{ $sub->plan?->label() ?? '—' }}{{ ! empty($sub->meta['granted_by_admin_id']) ? ' (granted)' : '' }}</td>
                    <td><span class="pill {{ $sub->status === 'active' ? 'ok' : 'gr' }}">{{ $sub->status }}{{ $sub->cancel_at_period_end && $sub->status === 'active' ? ', ends at period end' : '' }}</span></td>
                    <td class="sm">{{ $sub->ends_at?->format('d M Y') ?? '—' }}</td>
                    <td>
                        @if ($sub->status === 'active')
                            <details>
                                <summary class="btn gh sm" style="list-style:none">Manage</summary>
                                <div style="padding:10px 0;min-width:260px;white-space:normal">
                                    <form method="post" action="{{ route('admin.subscriptions.cancel', $sub) }}">
                                        @csrf
                                        <input class="inp" name="reason" placeholder="Reason" required minlength="3" aria-label="Reason to cancel">
                                        <select class="inp" name="when" style="margin-top:6px" aria-label="When"><option value="period_end">At period end</option><option value="now">Now</option></select>
                                        <button class="btn gh sm" type="submit" style="margin-top:6px">Cancel</button>
                                    </form>
                                    <form method="post" action="{{ route('admin.subscriptions.refund', $sub) }}" style="margin-top:10px">
                                        @csrf
                                        <input class="inp" name="reason" placeholder="Reason for refund" required minlength="3" aria-label="Reason for refund">
                                        <button class="btn gh sm" type="submit" style="margin-top:6px">Record refund and end</button>
                                    </form>
                                </div>
                            </details>
                        @else
                            <span class="xs mute">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="mute">No subscriptions yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:16px">{{ $subscriptions->links() }}</div>
    </div>
</x-admin-page>
