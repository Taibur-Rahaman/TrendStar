<x-app-shell title="Deal {{ $deal->reference }}">
    <div class="glass panel" style="padding:28px">
        <div class="row sb"><h1 style="font-size:24px">{{ $deal->title }}</h1><span class="pill or">{{ $deal->reference }} · {{ ucfirst(str_replace('_', ' ', $deal->status)) }}</span></div>
        <p class="mute">{{ $deal->brand->name }} hiring {{ $deal->creator->name }}</p>
        @if ($deal->guarantee_applies)<p><span class="pill gr">TrendStar Guarantee applies — first deal for this pair</span></p>@endif
        <div class="kv" style="margin-top:16px">
            <div><div class="lbl">Deal amount</div><div class="v">{{ \App\Support\Money::format((int) $deal->amount_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Add-ons</div><div class="v">{{ \App\Support\Money::format((int) $deal->addons_amount_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Gateway fee (brand pays separately)</div><div class="v">{{ \App\Support\Money::format((int) $deal->gateway_fee_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">TrendStar keeps (30%){{ $estimatedSplit ? ' (Estimated)' : '' }}</div><div class="v">{{ \App\Support\Money::format($estimatedSplit ? $estimatedSplit->commissionMinor : (int) $deal->commission_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Cashback{{ $estimatedSplit ? ' (Estimated)' : '' }}</div><div class="v">{{ \App\Support\Money::format($estimatedSplit ? $estimatedSplit->cashbackMinor : (int) $deal->cashback_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Creator receives{{ $estimatedSplit ? ' (Estimated)' : '' }}</div><div class="v">{{ \App\Support\Money::format($estimatedSplit ? $estimatedSplit->creatorNetMinor : (int) $deal->creator_net_minor, $deal->currency) }}</div></div>
        </div>
        @if ($estimatedSplit)
            <p class="xs mute" style="margin-top:8px">Estimated — finalised when the draft is approved; a 10% cashback may apply from the creator's 2nd deal this month.</p>
        @endif
        @if ($deal->payout_release_at)
            <p style="margin-top:14px"><strong>{{ $deal->holdDaysRemaining() }} days left</strong> on the 7-day payout hold. Releases {{ $deal->payout_release_at->format('M j, Y') }}.</p>
        @endif
        <div class="row gap8" style="margin-top:18px">
            @can('fund', $deal)
                <form method="post" action="{{ route('deals.fund', $deal) }}">@csrf<button class="btn or" type="submit">Fund escrow</button></form>
            @endcan
            @if ($deal->conversation)
                <a class="btn gh" href="{{ route('deals.chat', $deal->conversation) }}">Open chat</a>
            @endif
            <a class="btn gh" href="{{ route('deals.payout', $deal) }}">Payout</a>
        </div>
    </div>

    @if ($deal->milestones->isNotEmpty())
    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>Milestones (50/50)</h3>
        @foreach ($deal->milestones as $m)
            <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line)"><span>{{ $m->title }}</span><span>{{ \App\Support\Money::format((int) $m->amount_minor, $deal->currency) }} · {{ ucfirst($m->status) }}</span></div>
        @endforeach
    </div>
    @endif

    @if ($deal->addons->isNotEmpty())
    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>Add-ons</h3>
        @foreach ($deal->addons as $a)
            <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line)"><span>{{ $a->label }}</span><span>{{ \App\Support\Money::format((int) $a->amount_minor, $deal->currency) }}</span></div>
        @endforeach
    </div>
    @endif

    @if ($deal->brand_user_id === $user->id || $deal->creator_user_id === $user->id)
    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>Whitelisting &amp; promo code</h3>
        @if ($deal->brand_user_id === $user->id)
            @foreach ($deal->whitelistingLicenses as $lic)
                <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line)">
                    <span>{{ ucfirst($lic->platform) }} · {{ $lic->duration_days }} days · {{ ucfirst($lic->status) }}@if ($lic->expires_at) · until {{ $lic->expires_at->format('M j, Y') }}@endif</span>
                    @if ($lic->status === 'requested')
                        <form method="post" action="{{ route('whitelisting.activate', $lic) }}">@csrf<button class="btn or sm" type="submit">Activate</button></form>
                    @endif
                </div>
            @endforeach
            <form method="post" action="{{ route('deals.whitelisting.store', $deal) }}" style="margin-top:16px">
                @csrf
                <div class="fgrid">
                    <div class="fld"><label for="wl-platform">Platform</label>
                        <select class="inp" id="wl-platform" name="platform" required>
                            @foreach (config('trendstar.whitelisting.platforms') as $platform)
                                <option value="{{ $platform }}" @selected(old('platform') === $platform)>{{ ucfirst($platform) }}</option>
                            @endforeach
                        </select>
                        @error('platform')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label for="wl-duration">Duration</label>
                        <select class="inp" id="wl-duration" name="duration_days" required>
                            @foreach (config('trendstar.whitelisting.durations_days') as $days)
                                <option value="{{ $days }}" @selected((int) old('duration_days', 30) === $days)>{{ $days }} days</option>
                            @endforeach
                        </select>
                        @error('duration_days')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="choices" style="margin-top:12px"><label><input type="hidden" name="is_exclusive" value="0"><input type="checkbox" name="is_exclusive" value="1" @checked(old('is_exclusive'))> Exclusive</label></div>
                <button class="btn or" type="submit" style="margin-top:14px">Request whitelisting</button>
            </form>
            <p class="xs mute" style="margin-top:8px">The fee is a percent of the deal amount per 30 days and is included in the 30% platform cut. Activate a requested licence in one click when ready.</p>
        @endif
        @if ($deal->creator_user_id === $user->id && $deal->campaign_id !== null)
            <form method="post" action="{{ route('deals.promo-code.store', $deal) }}" style="margin-top:16px">
                @csrf
                <div class="fld" style="max-width:240px"><label for="commission_bps">Your commission (basis points, optional)</label>
                    <input class="inp" id="commission_bps" name="commission_bps" type="number" min="0" value="{{ old('commission_bps') }}">
                    @error('commission_bps')<div class="ferr">{{ $message }}</div>@enderror</div>
                <button class="btn or" type="submit" style="margin-top:14px">Get my promo code</button>
            </form>
            <p class="xs mute" style="margin-top:8px">Triple Pay: your promo code for this campaign. Leave the commission empty to use the default.</p>
        @endif
    </div>
    @endif

    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>Deliverables and drafts</h3>
        @forelse ($deal->deliverables as $d)
            <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line)">
                <span>{{ ucfirst($d->type) }} × {{ $d->quantity }} — {{ ucfirst(str_replace('_', ' ', $d->status)) }}</span>
                @if ($d->final_url)<a href="{{ $d->final_url }}" target="_blank" rel="noopener">Final link</a>@endif
            </div>
        @empty
            <p class="mute">No deliverables yet.</p>
        @endforelse
        @can('submitDraft', $deal)
            <form method="post" action="{{ route('deals.draft.store', $deal) }}" enctype="multipart/form-data" style="margin-top:16px">
                @csrf
                <div class="fld"><label for="draft">Upload draft (video or image)</label>
                    <input class="inp" id="draft" name="draft" type="file" accept="video/*,image/*" required>
                    @error('draft')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label for="caption">Caption</label>
                    <textarea class="inp" id="caption" name="caption" maxlength="2000">{{ old('caption') }}</textarea></div>
                <button class="btn or" type="submit">Submit draft</button>
            </form>
        @endcan
        @can('reviewDraft', $deal)
            <form method="post" action="{{ route('deals.draft.review', $deal) }}" style="margin-top:16px">
                @csrf
                <div class="fld"><label for="action">Review the draft</label>
                    <select class="inp" id="action" name="action" required>
                        <option value="approve">Approve</option>
                        <option value="request_revision">Request revision</option>
                    </select>
                    @error('action')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label for="extra_revision_fee">Extra revision fee (BDT, round 3+ only, min 100)</label>
                    <input class="inp" id="extra_revision_fee" name="extra_revision_fee" type="number" min="100" value="{{ old('extra_revision_fee') }}">
                    @error('extra_revision_fee')<div class="ferr">{{ $message }}</div>@enderror</div>
                <button class="btn or" type="submit">Submit review</button>
            </form>
            <p class="xs mute" style="margin-top:8px">Review within {{ config('trendstar.draft_review_hours') }} hours. Unflagged drafts auto-approve after {{ config('trendstar.draft_auto_approve_hours') }} hours. 2 revision rounds are free.</p>
        @endcan
        @can('submitFinalLink', $deal)
            <form method="post" action="{{ route('deals.final-link', $deal) }}" style="margin-top:16px">
                @csrf
                <div class="fld"><label for="final_url">Final public link (Facebook, Instagram, TikTok or YouTube)</label>
                    <input class="inp" id="final_url" name="final_url" type="url" value="{{ old('final_url') }}" required>
                    @error('final_url')<div class="ferr">{{ $message }}</div>@enderror</div>
                <button class="btn or" type="submit">Post final link</button>
            </form>
        @endcan
    </div>

    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>Reviews</h3>
        @forelse ($visibleReviews as $r)
            <div style="padding:10px 0;border-top:1px solid var(--line)"><strong>{{ $r->reviewer->name }}</strong> — {{ $r->rating }}/5 @if ($r->body)<p>{{ $r->body }}</p>@endif</div>
        @empty
            <p class="mute">No published reviews yet. Blind reviews publish together when both sides have reviewed, or after {{ config('trendstar.review_reveal_days') }} days.</p>
        @endforelse
        @can('review', $deal)
            @if (! $myReview)
                <form method="post" action="{{ route('deals.reviews.store', $deal) }}" style="margin-top:16px">
                    @csrf
                    <div class="fld"><label for="rating">Rating (1–5)</label>
                        <input class="inp" id="rating" name="rating" type="number" min="1" max="5" required>
                        @error('rating')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label for="body">Review</label>
                        <textarea class="inp" id="body" name="body" maxlength="2000">{{ old('body') }}</textarea></div>
                    <button class="btn or" type="submit">Submit review</button>
                </form>
            @else
                <p class="mute" style="margin-top:12px">Your review is submitted. It stays hidden until the other side reviews or the reveal deadline passes.</p>
            @endif
        @endcan
    </div>
</x-app-shell>
