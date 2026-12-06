<x-app-shell title="Schedule a live session">
    <div class="hd">
        <div>
            <div class="lbl">Live Selling / Page Takeover</div>
            <h1 style="margin-top:4px">Schedule a live session</h1>
        </div>
    </div>

    <div class="glass panel">
        <form method="post" action="{{ route('live-sessions.store') }}">
            @csrf

            <label class="lbl" for="creator_user_id">Creator</label>
            <select name="creator_user_id" id="creator_user_id" required>
                <option value="">Choose a creator</option>
                @foreach ($creators as $creator)
                    <option value="{{ $creator->id }}">{{ $creator->creatorProfile->display_name ?? $creator->name }}</option>
                @endforeach
            </select>
            @error('creator_user_id')<div class="err">{{ $message }}</div>@enderror

            <label class="lbl" for="title" style="margin-top:14px">Session title</label>
            <input type="text" name="title" id="title" value="{{ old('title') }}" required maxlength="255">
            @error('title')<div class="err">{{ $message }}</div>@enderror

            <label class="lbl" for="scheduled_at" style="margin-top:14px">Date and time</label>
            <input type="datetime-local" name="scheduled_at" id="scheduled_at" value="{{ old('scheduled_at') }}" required>
            @error('scheduled_at')<div class="err">{{ $message }}</div>@enderror

            <div style="display:flex;gap:16px;margin-top:14px">
                <div style="flex:1">
                    <label class="lbl" for="flat_fee">Flat fee (BDT)</label>
                    <input type="number" name="flat_fee" id="flat_fee" value="{{ old('flat_fee') }}" required min="0">
                    @error('flat_fee')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div style="flex:1">
                    <label class="lbl" for="affiliate_rate_percent">Affiliate rate % (blank = 10% default)</label>
                    <input type="number" name="affiliate_rate_percent" id="affiliate_rate_percent" value="{{ old('affiliate_rate_percent') }}" min="0" max="100">
                    @error('affiliate_rate_percent')<div class="err">{{ $message }}</div>@enderror
                </div>
            </div>

            <label class="lbl" for="promo_code" style="margin-top:14px">Promo code (optional)</label>
            <input type="text" name="promo_code" id="promo_code" value="{{ old('promo_code') }}" maxlength="40">
            <div class="s">The code is used for affiliate tracking. It is never shown in public summaries.</div>

            <label class="lbl" for="takeover_instructions" style="margin-top:14px">Takeover instructions (optional)</label>
            <textarea name="takeover_instructions" id="takeover_instructions" rows="3" maxlength="2000">{{ old('takeover_instructions') }}</textarea>

            <h3 style="margin-top:18px">Products</h3>
            <div class="s">At least one product. Add up to three here; more can be added later.</div>
            @for ($i = 0; $i < 3; $i++)
                <div style="display:flex;gap:12px;margin-top:10px">
                    <input type="text" name="products[{{ $i }}][name]" placeholder="Product name" value="{{ old("products.$i.name") }}" style="flex:2">
                    <input type="number" name="products[{{ $i }}][price]" placeholder="Price (BDT)" value="{{ old("products.$i.price") }}" min="0" style="flex:1">
                    <input type="url" name="products[{{ $i }}][url]" placeholder="Product link (optional)" value="{{ old("products.$i.url") }}" style="flex:2">
                </div>
            @endfor
            @error('products')<div class="err">{{ $message }}</div>@enderror

            <button class="btn or" type="submit" style="margin-top:18px">Schedule session</button>
        </form>
    </div>
</x-app-shell>
