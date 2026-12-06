<x-app-shell title="Deal {{ $deal->reference }}">
    <div class="glass panel" style="padding:28px">
        <div class="row sb"><h1 style="font-size:24px">{{ $deal->title }}</h1><span class="pill or">{{ $deal->reference }} · {{ ucfirst(str_replace('_', ' ', $deal->status)) }}</span></div>
        <p class="mute">{{ $deal->brand->name }} hiring {{ $deal->creator->name }}</p>
        @if ($deal->guarantee_applies)<p><span class="pill gr">TrendStar Guarantee applies — first deal for this pair</span></p>@endif
        <div class="kv" style="margin-top:16px">
            <div><div class="lbl">Deal amount</div><div class="v">{{ \App\Support\Money::format((int) $deal->amount_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Add-ons</div><div class="v">{{ \App\Support\Money::format((int) $deal->addons_amount_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Gateway fee (brand pays separately)</div><div class="v">{{ \App\Support\Money::format((int) $deal->gateway_fee_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">TrendStar keeps (30%)</div><div class="v">{{ \App\Support\Money::format((int) $deal->commission_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Cashback</div><div class="v">{{ \App\Support\Money::format((int) $deal->cashback_minor, $deal->currency) }}</div></div>
            <div><div class="lbl">Creator receives</div><div class="v">{{ \App\Support\Money::format((int) $deal->creator_net_minor, $deal->currency) }}</div></div>
        </div>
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
