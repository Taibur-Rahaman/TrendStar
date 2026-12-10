<x-layouts.base title="Post a clipping campaign">
<x-guest-topbar />
<x-flash />
<div class="wrap" style="max-width:720px;padding-top:28px;padding-bottom:48px">
    <div class="glass panel" style="padding:28px">
        <h1 style="font-size:26px;margin:0 0 8px">Post a clipping campaign</h1>
        <p class="mute" style="margin:0 0 20px;line-height:1.6">A creator posts your video on their own page and is paid per 1,000 views over 30 days. Your rate must be at or above the minimum rate for the category. The budget is held in escrow before the creator posts.</p>
        <form method="post" action="{{ route('clipping.campaigns.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="fld"><label for="title">Campaign title</label>
                <input class="inp" id="title" name="title" type="text" maxlength="120" value="{{ old('title') }}" required>
                @error('title')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="brief">Brief</label>
                <textarea class="inp" id="brief" name="brief" maxlength="2000">{{ old('brief') }}</textarea>
                @error('brief')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="category">Category</label>
                <select class="inp" id="category" name="category" required>
                    @foreach ($categories as $key => $label)<option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }} — minimum {{ \App\Support\Money::format((int) $floors[$key]) }} per 1,000 views</option>@endforeach
                </select>
                @error('category')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="rate_per_1000">Rate per 1,000 views (BDT)</label>
                <input class="inp" id="rate_per_1000" name="rate_per_1000" type="number" min="1" step="1" value="{{ old('rate_per_1000') }}" required>
                @error('rate_per_1000')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="budget">Escrow budget (BDT)</label>
                <input class="inp" id="budget" name="budget" type="number" min="100" step="1" value="{{ old('budget') }}" required>
                <div class="xs mute" style="margin-top:6px">The most the creator can earn. Unspent budget is returned after the 30-day window ends.</div>
                @error('budget')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="video_url">Video link (optional if you upload a file)</label>
                <input class="inp" id="video_url" name="video_url" type="url" maxlength="500" value="{{ old('video_url') }}">
                @error('video_url')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="video">Or upload the video (MP4, MOV or WebM, up to 100 MB)</label>
                <input class="inp" id="video" name="video" type="file" accept="video/mp4,video/quicktime,video/webm">
                @error('video')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="deadline">Deadline (optional)</label>
                <input class="inp" id="deadline" name="deadline" type="date" min="{{ now()->addDay()->toDateString() }}" value="{{ old('deadline') }}">
                <div class="xs mute" style="margin-top:6px">Pick a date, or type it — day, month, then year (use arrow keys to move between them).</div>
                @error('deadline')<div class="ferr">{{ $message }}</div>@enderror</div>
            <button class="btn or" type="submit" style="margin-top:16px">Post clipping campaign</button>
        </form>
    </div>
</div>
</x-layouts.base>
