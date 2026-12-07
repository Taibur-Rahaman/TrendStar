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
