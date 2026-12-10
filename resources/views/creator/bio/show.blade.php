<x-app-shell title="Verification" active="Verification">
    <div class="hd"><div><div class="lbl">Creator</div><h1 style="margin-top:4px">Bio verification</h1></div></div>
    <p class="mute sm" style="margin-top:8px">Prove you control a handle by putting a one-time code in its public bio. The code is valid for 15 minutes and allows 10 checks. A verified badge is re-checked every 90 days and before your first payout.</p>

    @if (session('bio_code'))
        <div class="glass panel" style="margin-top:16px;max-width:640px">
            <h3>Your code — shown once</h3>
            <p class="mono" style="font-size:28px;letter-spacing:2px;margin-top:8px">{{ session('bio_code') }}</p>
            <p class="mute sm" style="margin-top:8px">Put this code in your bio now. It will not be shown again.</p>
        </div>
    @endif

    <div class="glass panel" style="margin-top:16px;max-width:640px">
        <h3>{{ ucfirst($verification->platform) }} · {{ $verification->handle }}</h3>
        <p class="mute sm" style="margin-top:8px"><span class="pill {{ $verification->status === 'verified' ? 'ok' : 'blue' }}">{{ $verification->badgeLabel() }}</span></p>
        <p class="mute sm" style="margin-top:8px">Status: {{ ucfirst($verification->status) }} · Badge: {{ $verification->badgeLabel() }} · Checks used: {{ $verification->checks_used }} of 10 · Expires {{ $verification->expires_at?->format('d M Y, H:i') ?? '—' }}</p>
        @if ($verification->status === 'pending')
            <form method="post" action="{{ route('creator.bio.check', $verification) }}" style="margin-top:12px">
                @csrf
                <button class="btn gh sm" type="submit">Check now</button>
            </form>
            <form method="post" action="{{ route('creator.bio.proof', $verification) }}" style="margin-top:12px">
                @csrf
                <div class="fld">
                    <label for="proof_method">Submit proof</label>
                    <select class="inp" id="proof_method" name="method">
                        <option value="screenshot_manual">Screenshot + admin check</option>
                        <option value="bio_link">Unique bio link</option>
                        <option value="business_email">Code sent to business email</option>
                        <option value="video_comment">Code comment on your video</option>
                    </select>
                </div>
                <div class="fld">
                    <label for="screenshot_path">Screenshot path (if any)</label>
                    <input class="inp" id="screenshot_path" name="screenshot_path" placeholder="uploads/bio/shot.png">
                </div>
                <button class="btn or sm" type="submit" style="margin-top:12px">Submit proof</button>
            </form>
        @endif
        @if ($verification->admin_note)
            <p class="sm" style="margin-top:12px">Admin note: {{ $verification->admin_note }}</p>
        @endif
    </div>

    <p style="margin-top:16px"><a class="btn gh sm" href="{{ route('creator.bio.index') }}">Back to all verifications</a></p>
</x-app-shell>
