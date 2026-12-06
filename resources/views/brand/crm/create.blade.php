<x-app-shell title="New issue" active="Support">
    <div class="hd"><div><div class="lbl">Brand · {{ $brand->company_name }}</div><h1 style="margin-top:4px">New support issue</h1></div></div>
    <div class="glass panel" style="margin-top:16px;max-width:640px">
        <form method="post" action="{{ route('brand.crm.store') }}" novalidate>
            @csrf
            <div class="fld">
                <label for="title">Title</label>
                <input class="inp" id="title" name="title" value="{{ old('title') }}" required>
                @error('title')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="body">What happened?</label>
                <textarea class="inp" id="body" name="body" required>{{ old('body') }}</textarea>
                @error('body')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="category">Category</label>
                <select class="inp" id="category" name="category">
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(old('category') === $category)>{{ ucfirst($category) }}</option>
                    @endforeach
                </select>
                @error('category')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="priority">Priority</label>
                <select class="inp" id="priority" name="priority">
                    @foreach ($priorities as $priority)
                        <option value="{{ $priority }}" @selected(old('priority', 'medium') === $priority)>{{ ucfirst($priority) }}</option>
                    @endforeach
                </select>
                @error('priority')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="deal_id">Linked deal (optional)</label>
                <select class="inp" id="deal_id" name="deal_id">
                    <option value="">None</option>
                    @foreach ($deals as $deal)
                        <option value="{{ $deal->id }}" @selected(old('deal_id') == $deal->id)>{{ $deal->reference }} — {{ $deal->title }}</option>
                    @endforeach
                </select>
                @error('deal_id')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="campaign_id">Linked campaign (optional)</label>
                <select class="inp" id="campaign_id" name="campaign_id">
                    <option value="">None</option>
                    @foreach ($campaigns as $campaign)
                        <option value="{{ $campaign->id }}" @selected(old('campaign_id') == $campaign->id)>{{ $campaign->title }}</option>
                    @endforeach
                </select>
                @error('campaign_id')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="creator_profile_id">Linked creator (optional)</label>
                <select class="inp" id="creator_profile_id" name="creator_profile_id">
                    <option value="">None</option>
                    @foreach ($creators as $creator)
                        <option value="{{ $creator->id }}" @selected(old('creator_profile_id') == $creator->id)>{{ $creator->display_name }}</option>
                    @endforeach
                </select>
                @error('creator_profile_id')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <button class="btn or" type="submit" style="margin-top:20px">Create issue</button>
            <a class="btn gh" href="{{ route('brand.crm.index') }}" style="margin-top:20px">Cancel</a>
        </form>
    </div>
</x-app-shell>
