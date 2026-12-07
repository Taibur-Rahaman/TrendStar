<x-app-shell title="Brand profile" active="Brand profile">
    <div class="hd">
        <div><div class="lbl">Brand</div><h1 style="margin-top:4px">{{ $profile ? 'Edit your brand profile' : 'Create your brand profile' }}</h1></div>
        @if ($profile)<a class="btn or" href="{{ route('campaigns.create') }}"><x-icon name="plus" :size="16" />Post campaign</a>@endif
    </div>

    <form class="glass panel" method="post" action="{{ route('brand.profile.save') }}" enctype="multipart/form-data" novalidate>
        @csrf
        <div class="sec-title"><h3>Company</h3><span class="xs mute">Shown to creators</span></div>
        <div class="row gap16" style="margin-top:12px">
            <div class="photo-lg" style="border-radius:20px">
                @if ($profile?->logo_path)
                    <img src="{{ \App\Support\WebpImage::url($profile->logo_path) }}" alt="{{ $profile->company_name }} logo">
                @else
                    <x-avatar :initials="$profile?->initials() ?: auth()->user()->initials()" :seed="auth()->id()" size="lg" style="width:96px;height:96px;font-size:28px;border-radius:20px" />
                @endif
            </div>
            <div class="fld" style="margin:0"><label for="logo">Logo</label>
                <input class="inp" id="logo" type="file" name="logo" accept="image/jpeg,image/png,image/webp" style="padding-top:9px">
                <div class="xs mute" style="margin-top:6px">JPG, PNG or WebP up to 5 MB. Saved as WebP.</div>
                @error('logo')<div class="ferr">{{ $message }}</div>@enderror</div>
        </div>
        <div class="fgrid">
            <div class="fld"><label for="company_name">Company name</label>
                <input class="inp" id="company_name" name="company_name" value="{{ old('company_name', $profile?->company_name) }}" maxlength="190" required>
                @error('company_name')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="category">Main niche</label>
                <select class="inp" id="category" name="category">
                    @foreach ($categories as $key => $label)<option value="{{ $key }}" @selected(old('category', $profile?->category) === $key)>{{ $label }}</option>@endforeach
                </select>
                @error('category')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="industry">Industry</label>
                <input class="inp" id="industry" name="industry" value="{{ old('industry', $profile?->industry) }}" placeholder="Skincare, kitchenware, electronics" maxlength="100">
                @error('industry')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="website">Website or page link</label>
                <input class="inp" id="website" type="url" name="website" value="{{ old('website', $profile?->website) }}" placeholder="https://" maxlength="190">
                @error('website')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld span2"><label for="about">Business scope</label>
                <textarea class="inp" id="about" name="about" maxlength="2000" style="height:96px" placeholder="What you sell, who buys it, and the kind of creators you want to work with.">{{ old('about', $profile?->about) }}</textarea>
                @error('about')<div class="ferr">{{ $message }}</div>@enderror</div>
        </div>

        <div class="sec-title" style="margin-top:22px"><h3>Contact details</h3><span class="xs mute row gap4"><x-icon name="lock" :size="12" />Private</span></div>
        <div class="fgrid">
            <div class="fld"><label for="contact_name">Contact person</label>
                <input class="inp" id="contact_name" name="contact_name" value="{{ old('contact_name', $profile?->contact_name ?? auth()->user()->name) }}" maxlength="120">
                @error('contact_name')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="contact_email">Contact email</label>
                <input class="inp" id="contact_email" type="email" name="contact_email" value="{{ old('contact_email', $profile?->contact_email) }}" maxlength="190">
                @error('contact_email')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="contact_phone">Contact phone</label>
                <input class="inp" id="contact_phone" type="tel" name="contact_phone" value="{{ old('contact_phone', $profile?->contact_phone) }}" placeholder="01712345678" maxlength="20">
                @error('contact_phone')<div class="ferr">{{ $message }}</div>@enderror</div>
        </div>

        <div class="sec-title" style="margin-top:22px"><h3>Billing details</h3><span class="xs mute row gap4"><x-icon name="lock" :size="12" />Private, used on invoices</span></div>
        <div class="fgrid">
            <div class="fld"><label for="billing_name">Billing name</label>
                <input class="inp" id="billing_name" name="billing_name" value="{{ old('billing_name', $profile?->billing_name) }}" maxlength="190">
                @error('billing_name')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="billing_tax_id">BIN / TIN (optional)</label>
                <input class="inp" id="billing_tax_id" name="billing_tax_id" value="{{ old('billing_tax_id', $profile?->billing_tax_id) }}" maxlength="60">
                @error('billing_tax_id')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld span2"><label for="billing_address">Billing address</label>
                <textarea class="inp" id="billing_address" name="billing_address" maxlength="500" style="height:72px">{{ old('billing_address', $profile?->billing_address) }}</textarea>
                @error('billing_address')<div class="ferr">{{ $message }}</div>@enderror</div>
        </div>

        <div class="note" style="margin-top:18px"><x-icon name="lock" :size="16" /><span>Contact and billing details are only visible to your account and TrendStar staff. Creators talk to you through deal chat.</span></div>
        <button class="btn or" type="submit" style="margin-top:18px">{{ $profile ? 'Save brand profile' : 'Create brand profile' }}</button>
    </form>
</x-app-shell>
