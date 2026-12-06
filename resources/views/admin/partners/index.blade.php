<x-layouts.base title="Partners">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin only</div><h1 style="margin-top:4px">Partner history</h1></div></div>
    @include('admin.partials.nav')
    <x-flash />
    <p class="mute sm" style="margin-top:8px">Only an admin sets or changes a partner. A change applies to deals after its date and never resets the decay position.</p>

    @isset($selectedBrand)
        <div class="glass panel" style="margin-top:16px;max-width:720px">
            <h3>{{ $selectedBrand->company_name }}</h3>
            <p class="mute sm" style="margin-top:8px">Showing partner history for this brand only.</p>
        </div>
    @endisset

    <div class="glass panel" style="margin-top:16px;max-width:720px">
        <h3>Assign a partner</h3>
        <form method="post" action="{{ route('admin.partners.store') }}" novalidate>
            @csrf
            <div class="fld">
                <label for="brand_profile_id">Brand</label>
                <select class="inp" id="brand_profile_id" name="brand_profile_id" required>
                    @foreach ($brands as $brand)
                        <option value="{{ $brand->id }}" @selected(isset($selectedBrand) && $selectedBrand->id === $brand->id)>{{ $brand->company_name }}</option>
                    @endforeach
                </select>
                @error('brand_profile_id')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="partner_user_id">Partner (user ID)</label>
                <input class="inp" id="partner_user_id" name="partner_user_id" type="number" min="1" value="{{ old('partner_user_id') }}" required>
                @error('partner_user_id')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="partner_role">Role</label>
                <select class="inp" id="partner_role" name="partner_role">
                    <option value="first_referrer">First referrer</option>
                    <option value="position_holder">Position holder</option>
                </select>
                @error('partner_role')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="from_date">From date</label>
                <input class="inp" id="from_date" name="from_date" type="date" value="{{ old('from_date', now()->toDateString()) }}" required>
                @error('from_date')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="change_reason">Reason</label>
                <input class="inp" id="change_reason" name="change_reason" value="{{ old('change_reason') }}">
            </div>
            <button class="btn or" type="submit" style="margin-top:20px">Assign partner</button>
        </form>
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>History</h3>
        @forelse ($history as $entry)
            <div style="padding:12px 0;border-top:1px solid var(--line)">
                <span class="b">{{ $entry->brandProfile->company_name ?? '—' }}</span>
                <span class="sm mute"> · {{ $entry->partner->name ?? '—' }} ({{ str_replace('_', ' ', $entry->partner_role) }}) · {{ $entry->from_date->format('d M Y') }} → {{ $entry->to_date?->format('d M Y') ?? 'present' }} · Changed by {{ $entry->changedBy->name ?? '—' }}</span>
                @if ($entry->change_reason)<p class="sm" style="margin-top:6px">{{ $entry->change_reason }}</p>@endif
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No partner history yet.</p>
        @endforelse
        <div style="margin-top:16px">{{ $history->links() }}</div>
    </div>

    <div class="glass panel" style="margin-top:16px">
        <h3>Brands</h3>
        @forelse ($brands as $brand)
            <div style="padding:10px 0;border-top:1px solid var(--line)">
                <a href="{{ route('admin.partners.show', $brand) }}">{{ $brand->company_name }}</a>
            </div>
        @empty
            <p class="mute" style="padding:12px 0">No brands yet.</p>
        @endforelse
    </div>
</div>
</x-layouts.base>
