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

    @if ($profile)
        <div class="glass panel" style="margin-top:16px;max-width:640px">
            <h3>Get a code</h3>
            <form method="post" action="{{ route('creator.bio.store') }}" novalidate>
                @csrf
                <div class="fld">
                    <label for="platform">Platform</label>
                    <select class="inp" id="platform" name="platform">
                        @foreach ($platforms as $platform)
                            <option value="{{ $platform }}">{{ ucfirst($platform) }}</option>
                        @endforeach
                    </select>
                    @error('platform')<div class="ferr">{{ $message }}</div>@enderror
                </div>
                <div class="fld">
                    <label for="handle">Handle</label>
                    <input class="inp" id="handle" name="handle" value="{{ old('handle') }}" placeholder="@yourhandle" required>
                    @error('handle')<div class="ferr">{{ $message }}</div>@enderror
                </div>
                <div class="fld">
                    <label for="method">Proof method</label>
                    <select class="inp" id="method" name="method">
                        <option value="bio_code">Code in bio</option>
                        <option value="bio_link">Unique bio link</option>
                        <option value="business_email">Code sent to business email</option>
                        <option value="video_comment">Code comment on your video</option>
                        <option value="screenshot_manual">Screenshot + admin check</option>
                    </select>
                    @error('method')<div class="ferr">{{ $message }}</div>@enderror
                </div>
                <button class="btn or" type="submit" style="margin-top:20px">Issue a code</button>
            </form>
        </div>

        @isset($selected)
            <div class="glass panel" style="margin-top:16px;max-width:640px">
                <h3>{{ ucfirst($selected->platform) }} · {{ $selected->handle }}</h3>
                <p class="mute sm" style="margin-top:8px">Status: {{ ucfirst($selected->status) }} · Badge: {{ $selected->badgeLabel() }} · Checks used: {{ $selected->checks_used }} of 10 · Expires {{ $selected->expires_at->format('d M Y, H:i') }}</p>
                @if ($selected->status === 'pending')
                    <form method="post" action="{{ route('creator.bio.check', $selected) }}" style="margin-top:12px">
                        @csrf
                        <button class="btn gh sm" type="submit">Check now</button>
                    </form>
                    <form method="post" action="{{ route('creator.bio.proof', $selected) }}" style="margin-top:12px">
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
                @if ($selected->admin_note)
                    <p class="sm" style="margin-top:12px">Admin note: {{ $selected->admin_note }}</p>
                @endif
            </div>
        @endisset

        <div class="glass panel" style="margin-top:16px;max-width:640px">
            <h3>Your verifications</h3>
            @forelse ($verifications as $verification)
                <a href="{{ route('creator.bio.show', $verification) }}" style="display:block;text-decoration:none;color:inherit;padding:12px 0;border-top:1px solid var(--line)">
                    <span class="row sb"><span class="b">{{ ucfirst($verification->platform) }} · {{ $verification->handle }}</span><span class="pill {{ $verification->status === 'verified' ? 'ok' : 'blue' }}">{{ $verification->badgeLabel() }}</span></span>
                    <span class="sm mute">{{ ucfirst($verification->status) }} · {{ $verification->created_at->format('d M Y') }}</span>
                </a>
            @empty
                <p class="mute" style="padding:12px 0">No verifications yet.</p>
            @endforelse
        </div>

        <div class="glass panel" style="margin-top:16px;max-width:640px">
            <h3>Connected accounts</h3>
            @forelse ($accounts as $account)
                <div style="padding:12px 0;border-top:1px solid var(--line)">
                    <span class="b">{{ ucfirst($account->platform) }} · {{ $account->handle }}</span>
                    <span class="pill blue" style="margin-left:8px">Connected</span>
                </div>
            @empty
                <p class="mute" style="padding:12px 0">No connected accounts yet. Connected accounts show a separate "Connected" badge.</p>
            @endforelse
        </div>
    @else
        <div class="glass panel" style="margin-top:16px;max-width:560px">
            <p class="mute">Create a creator profile first to verify your handles.</p>
            <a class="btn or" href="{{ route('creator.profile.edit') }}" style="margin-top:16px"><x-icon name="plus" :size="16" />Create your creator profile</a>
        </div>
    @endif
</x-app-shell>
