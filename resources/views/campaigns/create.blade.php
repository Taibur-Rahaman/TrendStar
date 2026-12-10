<x-app-shell title="Post a campaign">
    <div class="glass panel" style="padding:28px;max-width:760px">
        <h1 style="font-size:24px;margin-bottom:6px">Post a campaign</h1>
        <p class="mute">Brands pay 0% — you pay the creator's rate, nothing extra.</p>
        <form method="post" action="{{ route('campaigns.store') }}" style="margin-top:18px">
            @csrf
            <div class="fld"><label for="title">Title</label>
                <input class="inp" id="title" name="title" type="text" maxlength="120" value="{{ old('title') }}" required>
                @error('title')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="brief">Brief</label>
                <textarea class="inp" id="brief" name="brief" maxlength="5000">{{ old('brief') }}</textarea>
                @error('brief')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="category">Topic</label>
                <select class="inp" id="category" name="category" required>
                    @foreach ($categories as $key => $label)
                        <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('category')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="video_types">Video types (comma separated)</label>
                <input class="inp" id="video_types" name="video_types_text" type="text" value="{{ old('video_types_text') }}" placeholder="Reel, Story">
                <div class="xs mute" style="margin-top:6px">Separate video types with commas.</div></div>
            <div class="row gap8">
                <div class="fld" style="flex:1"><label for="budget_min">Budget min (BDT)</label>
                    <input class="inp" id="budget_min" name="budget_min" type="number" min="100" value="{{ old('budget_min') }}" required>
                    @error('budget_min')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld" style="flex:1"><label for="budget_max">Budget max (BDT)</label>
                    <input class="inp" id="budget_max" name="budget_max" type="number" min="100" value="{{ old('budget_max') }}" required>
                    @error('budget_max')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="fld"><label for="deadline">Deadline</label>
                <input class="inp" id="deadline" name="deadline" type="date" min="{{ now()->addDay()->toDateString() }}" value="{{ old('deadline') }}">
                <div class="xs mute" style="margin-top:6px">Pick a date, or type it — day, month, then year (use arrow keys to move between them).</div>
                @error('deadline')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="deliverables">Deliverables (one per line)</label>
                <textarea class="inp" id="deliverables" name="deliverables_text" rows="3">{{ old('deliverables_text') }}</textarea>
                <div class="xs mute" style="margin-top:6px">Example: 1 Reel, 3 Stories.</div></div>
            <button class="btn or" type="submit" style="margin-top:16px">Post campaign</button>
        </form>
    </div>
</x-app-shell>
