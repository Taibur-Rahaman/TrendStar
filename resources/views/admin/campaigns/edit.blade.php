<x-admin-page :title="'Campaign '.$campaign->id" label="Admin · Campaigns" :heading="$campaign->title">
    <div class="glass panel" style="margin-top:16px;max-width:640px">
        <p class="sm mute">Brand: {{ $campaign->owner?->name ?? '—' }}. Pausing or closing hides the campaign from Discover and stops new applications. Deals already hired are not touched.</p>
        <form method="post" action="{{ route('admin.campaigns.update', $campaign) }}">
            @csrf @method('patch')
            <div class="fld"><label for="title">Title</label><input class="inp" id="title" name="title" value="{{ old('title', $campaign->title) }}" required minlength="3" maxlength="160"></div>
            <div class="fld"><label for="deadline">Deadline</label><input class="inp" id="deadline" name="deadline" type="date" value="{{ old('deadline', $campaign->deadline?->toDateString()) }}"></div>
            <div class="fld">
                <label for="status">Status</label>
                <select class="inp" id="status" name="status">
                    @foreach ($statuses as $s)<option value="{{ $s }}" @selected(old('status', $campaign->status) === $s)>{{ ucfirst($s) }}</option>@endforeach
                </select>
            </div>
            <div class="fld"><label for="reason">Reason</label><input class="inp" id="reason" name="reason" value="{{ old('reason') }}" required minlength="3" maxlength="500"></div>
            <button class="btn or" type="submit" style="margin-top:16px">Save</button>
            <a class="btn gh" href="{{ route('admin.campaigns.index') }}" style="margin-top:16px">Back</a>
        </form>
    </div>
</x-admin-page>
