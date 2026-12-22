<x-admin-page title="Invite codes" label="Admin · Invite &amp; Earn">
    <div class="glass panel" style="margin-top:16px">
        <p class="sm">
            <strong>{{ $counts['codes'] }} codes issued</strong> ·
            {{ $counts['active'] }} active ·
            {{ $counts['revoked'] }} revoked ·
            {{ $counts['signups'] }} signups arrived through an invite link ·
            {{ $counts['bindings'] }} brand bindings
            @if ($unknownSignupCodes > 0)
                · <strong>{{ $unknownSignupCodes }} signup(s) name a code that is not issued</strong>
            @endif
        </p>
        <form method="get" action="{{ route('admin.invite-codes.index') }}" class="row filter-bar" style="gap:10px;flex-wrap:wrap;margin-top:14px">
            <input class="inp" type="search" name="q" value="{{ $q }}" placeholder="Code, owner name or email" style="max-width:320px" aria-label="Search invite codes">
            <button class="btn gh" type="submit"><x-icon name="search" :size="14" />Search</button>
        </form>
        <table style="margin-top:14px">
            <thead><tr><th>Code</th><th>Owner</th><th>Status</th><th>Issued</th><th>Signups via code</th><th>Brands bound</th></tr></thead>
            <tbody>
            @forelse ($codes as $code)
                <tr>
                    <td class="mono sm b">{{ $code->code }}</td>
                    <td class="sm">{{ $code->user?->name ?? '—' }}@if ($code->user?->email)<br><span class="mute">{{ $code->user->email }}</span>@endif</td>
                    <td class="sm"><strong>{{ ucfirst($code->status) }}</strong></td>
                    <td class="sm">{{ $code->created_at?->format('d M Y') ?? '—' }}</td>
                    <td class="sm">{{ $code->signups_count }}</td>
                    <td class="sm">{{ $code->uses_count }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="mute">{{ $q !== '' ? 'No invite codes match.' : 'No invite codes have been issued yet.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:16px">{{ $codes->links() }}</div>
    </div>

    <div class="glass panel" style="margin-top:16px">
        <p class="sm"><strong>Recent brand bindings</strong> <span class="mute">— a code bound to a brand when the brand joined or a partner was assigned</span></p>
        <table style="margin-top:14px">
            <thead><tr><th>Date</th><th>Code</th><th>Brand</th><th>Place</th><th>Role</th></tr></thead>
            <tbody>
            @forelse ($recentUses as $use)
                <tr>
                    <td class="sm">{{ $use->created_at?->format('d M Y H:i') ?? '—' }}</td>
                    <td class="mono sm b">{{ $use->code?->code ?? '—' }}</td>
                    <td class="sm">{{ $use->brandProfile?->company_name ?? '—' }}</td>
                    <td class="sm">{{ ucfirst($use->used_at_place) }}</td>
                    <td class="sm">{{ $use->role ? ucfirst($use->role) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="mute">No brand bindings recorded yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <p class="sm mute" style="margin-top:10px">
            Read-only, admin only — nothing here appears on brand or creator screens, and
            amounts stay on the Ledger, Claims and Payouts pages. Share-link visits are not
            recorded (the link only remembers the code for signup), so there are no click
            counts to show; “Signups via code” counts accounts that registered after arriving
            through that code.
        </p>
    </div>
</x-admin-page>
