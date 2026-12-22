<x-app-shell title="Settings" active="Settings">
    @php $isBrand = $user->active_mode === \App\Enums\Mode::Brand; @endphp
    <div class="hd"><div><div class="lbl">Account</div><h1 style="margin-top:4px">Settings</h1></div></div>

    <section class="glass panel" id="mode">
        <h3>Working mode</h3>
        <p class="mute sm" style="margin-top:6px">One account works both ways. Switch between hiring creators and getting hired at any time.</p>
        <form method="post" action="{{ route('mode.update') }}" class="row gap8" style="margin-top:14px">@csrf
            <button class="btn {{ $isBrand ? 'gh' : 'or' }}" name="mode" value="creator" @if(! $isBrand) aria-pressed="true" @endif><x-icon name="video" :size="16" /> Creator mode</button>
            <button class="btn {{ $isBrand ? 'or' : 'gh' }}" name="mode" value="brand" @if($isBrand) aria-pressed="true" @endif><x-icon name="briefcase" :size="16" /> Brand mode</button>
        </form>
        <div class="row gap8" style="margin-top:14px">
            <a class="btn gh sm" href="{{ route('creator.profile.edit') }}"><x-icon name="user" :size="14" /> Creator profile</a>
            <a class="btn gh sm" href="{{ route('brand.profile.edit') }}"><x-icon name="briefcase" :size="14" /> Brand profile</a>
        </div>
    </section>

    <section class="glass panel" id="security" style="margin-top:16px">
        <h3>Security</h3>
        <p class="mute sm" style="margin-top:6px">Change the password you use to sign in. Changing it signs out your other sessions.</p>
        <div class="row gap8" style="margin-top:14px">
            <a class="btn gh sm" href="{{ route('settings.password.edit') }}"><x-icon name="lock" :size="14" /> Change password</a>
        </div>
    </section>

    <section class="glass panel" id="language" style="margin-top:16px">
        <h3>Language</h3>
        <div class="note" style="margin-top:10px"><x-icon name="globe" :size="16" /> <span>TrendStar is in English for now. A Bangla option will be added here, in Settings, in a later update.</span></div>
    </section>

    <section class="glass panel" id="notifications" style="margin-top:16px">
        <h3>Notifications</h3>
        <form method="post" action="{{ route('settings.notifications.update') }}" style="margin-top:10px">@csrf @method('PUT')
            @foreach ($preferences as $key => $label)
                <label class="check"><input type="checkbox" name="notify[{{ $key }}]" value="1" @checked($user->wantsNotification($key))> {{ $label }}</label>
            @endforeach
            <label class="check" style="color:var(--mute)"><input type="checkbox" checked disabled> Handle re-check reminders (always on, needed before payouts)</label>
            <button class="btn dk sm" type="submit" style="margin-top:14px">Save notification settings</button>
        </form>

        <div class="row sb" style="margin-top:22px"><div class="b sm">Recent notifications</div>
            @if ($notifications->whereNull('read_at')->isNotEmpty())
                <form method="post" action="{{ route('settings.notifications.read') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="check" :size="14" /> Mark all read</button></form>
            @endif
        </div>
        @forelse ($notifications as $n)
            @php
                $d = $n->data;
                $text = match ($d['type'] ?? null) {
                    'crm_issue_status' => 'Issue "'.($d['title'] ?? '').'" moved to '.str_replace('_', ' ', $d['to'] ?? ''),
                    'dispute_status' => 'A dispute moved to '.str_replace('_', ' ', $d['to'] ?? ''),
                    'bio_recheck_due' => 'Re-check due for '.($d['handle'] ?? 'your handle').' on '.ucfirst($d['platform'] ?? ''),
                    'bio_first_payout_check' => $d['message'] ?? 'Verify your bio before your first payout.',
                    default => 'Account update',
                };
                $url = $d['url'] ?? null;
            @endphp
            <div class="irow">
                @if (! $n->read_at)<span class="pill or">New</span>@endif
                <div class="f1 sm">{{ $text }}<div class="xs mute">{{ $n->created_at->diffForHumans() }}</div></div>
                @if ($url && str_starts_with($url, url('/')))<a class="btn gh sm" href="{{ $url }}">Open</a>@endif
            </div>
        @empty
            <p class="mute sm" style="padding:10px 0">No notifications yet.</p>
        @endforelse
    </section>
</x-app-shell>
