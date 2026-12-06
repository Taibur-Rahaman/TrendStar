<x-layouts.base title="Dispute">
<header class="top">
    <x-logo />
    <span class="pill" style="background:#0E0E12;color:#fff;height:24px"><x-icon name="shield" :size="14" />Admin console</span>
    <div style="flex:1"></div>
    <span class="sm mute">{{ auth('admin')->user()->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn gh sm" type="submit"><x-icon name="log-out" :size="14" />Sign out</button></form>
</header>
<div class="wrap" style="padding-top:28px;padding-bottom:48px">
    <div class="hd"><div><div class="lbl">Admin · {{ ucfirst(str_replace('_', ' ', $dispute->status)) }}</div><h1 style="margin-top:4px">{{ $dispute->deal->reference }} — {{ ucfirst(str_replace('_', ' ', $dispute->reason)) }}</h1></div>
    <a class="btn gh" href="{{ route('admin.disputes.index') }}">All disputes</a></div>
    @include('admin.partials.nav')
    <x-flash />
    <div class="glass panel" style="margin-top:16px;max-width:720px">
        <p class="mute sm">Deal: {{ $dispute->deal->title }} · Brand: {{ $dispute->deal->brand->name ?? '—' }} · Creator: {{ $dispute->deal->creator->name ?? '—' }} · Raised by: {{ $dispute->raisedBy->name ?? '—' }} · {{ $dispute->created_at->format('d M Y, H:i') }}</p>
        <p style="margin-top:12px">{{ $dispute->description }}</p>
        <p class="sm" style="margin-top:12px">Guarantee (first deal of this brand and creator pair): <span class="b">{{ $guaranteeCovered ? 'Covered — replacement is available' : 'Not covered — replacement is not available' }}</span></p>
        @if ($dispute->resolution)
            <h3 style="margin-top:20px">Resolution</h3>
            <p style="margin-top:8px">{{ $dispute->resolution }}</p>
        @endif
        @if ($dispute->admin_note)
            <h3 style="margin-top:20px">Admin note</h3>
            <p style="margin-top:8px">{{ $dispute->admin_note }}</p>
        @endif
    </div>

    @if ($dispute->isOpen())
        <div class="glass panel" style="margin-top:16px;max-width:720px">
            <h3>Resolve</h3>
            <form method="post" action="{{ route('admin.disputes.update', $dispute) }}" novalidate>
                @csrf @method('PATCH')
                <div class="fld">
                    <label for="outcome">Outcome</label>
                    <select class="inp" id="outcome" name="outcome">
                        <option value="investigating">Mark as investigating</option>
                        <option value="resolved_refund">Refund the brand</option>
                        <option value="resolved_release">Release to the creator</option>
                        <option value="resolved_replacement" @disabled(! $guaranteeCovered)>Replacement (Guarantee-only)</option>
                        <option value="closed">Close without action</option>
                    </select>
                    @error('outcome')<div class="ferr">{{ $message }}</div>@enderror
                </div>
                <div class="fld">
                    <label for="refund_amount_minor">Refund amount (minor units, refund only)</label>
                    <input class="inp" id="refund_amount_minor" name="refund_amount_minor" type="number" min="0" value="{{ old('refund_amount_minor') }}">
                </div>
                <div class="fld">
                    <label for="resolution">Resolution note</label>
                    <textarea class="inp" id="resolution" name="resolution">{{ old('resolution') }}</textarea>
                </div>
                <button class="btn or" type="submit" style="margin-top:20px">Save resolution</button>
            </form>
        </div>
        <div class="glass panel" style="margin-top:16px;max-width:720px">
            <h3>Add a note</h3>
            <form method="post" action="{{ route('admin.disputes.note', $dispute) }}">
                @csrf
                <div class="fld">
                    <label for="admin_note">Note</label>
                    <textarea class="inp" id="admin_note" name="admin_note" required></textarea>
                </div>
                <button class="btn gh" type="submit" style="margin-top:12px">Add note</button>
            </form>
        </div>
    @endif
</div>
</x-layouts.base>
