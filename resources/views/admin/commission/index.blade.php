<x-layouts.base title="Commission rules">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin</div><h1 style="margin-top:4px">Commission rules</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />
    <div class="glass panel" style="margin-top:16px;max-width:560px">
        <h3>Money rules</h3>
        <p class="xs mute" style="margin-top:6px">Changes apply to payouts immediately and are audit-logged with the old and new value.</p>
        <form method="post" action="{{ route('admin.settings.commission.update') }}" novalidate>
            @csrf @method('PATCH')
            <div class="fld">
                <label for="brand_fee_percent">Brand fee (%)</label>
                <input class="inp" id="brand_fee_percent" name="brand_fee_percent" type="number" min="0" max="100" step="1" value="{{ old('brand_fee_percent', $editable['brand_fee_percent'] ?? '') }}">
                @error('brand_fee_percent')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="creator_commission_percent">Creator commission (% of deal)</label>
                <input class="inp" id="creator_commission_percent" name="creator_commission_percent" type="number" min="0" max="100" step="1" value="{{ old('creator_commission_percent', $editable['creator_commission_percent'] ?? '') }}">
                @error('creator_commission_percent')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="monthly_cashback_percent">Monthly cashback (% of deal)</label>
                <input class="inp" id="monthly_cashback_percent" name="monthly_cashback_percent" type="number" min="0" max="100" step="1" value="{{ old('monthly_cashback_percent', $editable['monthly_cashback_percent'] ?? '') }}">
                @error('monthly_cashback_percent')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="cashback_from_deal_number">Cashback from deal number (in the month)</label>
                <input class="inp" id="cashback_from_deal_number" name="cashback_from_deal_number" type="number" min="1" step="1" value="{{ old('cashback_from_deal_number', $editable['cashback_from_deal_number'] ?? '') }}">
                @error('cashback_from_deal_number')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="payout_hold_days">Payout hold (days)</label>
                <input class="inp" id="payout_hold_days" name="payout_hold_days" type="number" min="1" step="1" value="{{ old('payout_hold_days', $editable['payout_hold_days'] ?? '') }}">
                @error('payout_hold_days')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="draft_review_hours">Draft review window (hours)</label>
                <input class="inp" id="draft_review_hours" name="draft_review_hours" type="number" min="1" step="1" value="{{ old('draft_review_hours', $editable['draft_review_hours'] ?? '') }}">
                @error('draft_review_hours')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="draft_auto_approve_hours">Draft auto-approve (hours)</label>
                <input class="inp" id="draft_auto_approve_hours" name="draft_auto_approve_hours" type="number" min="1" step="1" value="{{ old('draft_auto_approve_hours', $editable['draft_auto_approve_hours'] ?? '') }}">
                @error('draft_auto_approve_hours')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="referral_total_cap_bps">Referral total cap (% of deal)</label>
                <input class="inp" id="referral_total_cap_bps" name="referral_total_cap_bps" type="number" min="0" max="100" step="1" value="{{ old('referral_total_cap_bps', $editable['referral_total_cap_bps'] ?? '') }}">
                @error('referral_total_cap_bps')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="row sb" style="padding:11px 0;border-top:1px solid var(--line);margin-top:6px"><span class="mute">Referral first deal</span><span class="mono sm b">{{ $rules['Referral first deal'] ?? '' }}</span></div>
            <div class="row sb" style="padding:11px 0;border-top:1px solid var(--line)"><span class="mute">Referral later deals</span><span class="mono sm b">{{ $rules['Referral later deals'] ?? '' }}</span></div>
            <div class="row sb" style="padding:11px 0;border-top:1px solid var(--line)"><span class="mute">Referral position holder</span><span class="mono sm b">{{ $rules['Referral position holder'] ?? '' }}</span></div>
            <div class="row sb" style="padding:11px 0;border-top:1px solid var(--line);margin-top:6px"><span class="mute">Guarantee scope</span><span class="mono sm b">First deal of a brand and creator pair</span></div>
            <h3 style="margin-top:20px">Contact settings</h3>
            <div class="fld">
                <label for="admin_contact_email">Admin contact email</label>
                <input class="inp" id="admin_contact_email" name="admin_contact_email" type="email" value="{{ old('admin_contact_email', $editable['admin_contact_email'] ?? '') }}">
                @error('admin_contact_email')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="verification_note">Verification note (shown to creators)</label>
                <textarea class="inp" id="verification_note" name="verification_note">{{ old('verification_note', $editable['verification_note'] ?? '') }}</textarea>
                @error('verification_note')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            @error('locked')<div class="ferr">{{ $message }}</div>@enderror
            <button class="btn or" type="submit" style="margin-top:20px">Save settings</button>
        </form>
    </div>
</div>
</x-layouts.base>
