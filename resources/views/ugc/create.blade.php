<x-layouts.base title="Upload to the UGC Library">
<x-guest-topbar />
<x-flash />
<div class="wrap" style="max-width:720px;padding-top:28px;padding-bottom:48px">
    <div class="glass panel" style="padding:28px">
        <h1 style="font-size:26px;margin:0 0 8px">Upload to the UGC Library</h1>
        <p class="mute" style="margin:0 0 20px;line-height:1.6">Brands buy your ready-made videos instantly. Set a non-exclusive price (required) and an exclusive price (optional, at least the non-exclusive price). An exclusive sale closes the listing.</p>
        <form method="post" action="{{ route('ugc.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="fld"><label for="title">Title</label>
                <input class="inp" id="title" name="title" type="text" maxlength="120" value="{{ old('title') }}" required>
                @error('title')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="description">Description</label>
                <textarea class="inp" id="description" name="description" maxlength="2000">{{ old('description') }}</textarea>
                @error('description')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="niche">Niche</label>
                <select class="inp" id="niche" name="niche" required>
                    <option value="" disabled @selected(old('niche') === null)>Select niche</option>
                    @foreach ($categories as $key => $label)<option value="{{ $key }}" @selected(old('niche') === $key)>{{ $label }}</option>@endforeach
                </select>
                @error('niche')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="duration_seconds">Length in seconds (optional)</label>
                <input class="inp" id="duration_seconds" name="duration_seconds" type="number" min="1" max="3600" value="{{ old('duration_seconds') }}">
                @error('duration_seconds')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="video">Video (MP4, MOV or WebM, up to 100 MB)</label>
                <input class="inp" id="video" name="video" type="file" accept="video/mp4,video/quicktime,video/webm" required>
                @error('video')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="thumbnail">Thumbnail image (optional, up to 5 MB)</label>
                <input class="inp" id="thumbnail" name="thumbnail" type="file" accept="image/jpeg,image/png,image/webp">
                @error('thumbnail')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="price">Non-exclusive price (BDT)</label>
                <input class="inp" id="price" name="price" type="number" min="100" step="1" value="{{ old('price') }}" required>
                @error('price')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="exclusive_price">Exclusive price (BDT, optional)</label>
                <input class="inp" id="exclusive_price" name="exclusive_price" type="number" min="100" step="1" value="{{ old('exclusive_price') }}">
                <div class="xs mute" style="margin-top:6px">Must be at least the non-exclusive price. Leave empty to offer non-exclusive only.</div>
                @error('exclusive_price')<div class="ferr">{{ $message }}</div>@enderror</div>
            <button class="btn or" type="submit" style="margin-top:16px">Add to the library</button>
        </form>
    </div>
</div>
</x-layouts.base>
