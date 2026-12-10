<x-app-shell title="Open a dispute" active="Disputes">
    <div class="hd"><div><div class="lbl">Brand</div><h1 style="margin-top:4px">Open a dispute</h1></div></div>
    <div class="glass panel" style="margin-top:16px;max-width:640px">
        <p class="mute sm">A dispute can only be opened while the deal is inside its 7-day hold. After the hold ends, disputes are closed for that deal.</p>
        <form method="post" action="{{ route('brand.disputes.store') }}" novalidate>
            @csrf
            <div class="fld">
                <label for="deal_id">Deal</label>
                <select class="inp" id="deal_id" name="deal_id" required>
                    @foreach ($deals as $deal)
                        <option value="{{ $deal->id }}" @selected(old('deal_id') == $deal->id)>{{ $deal->reference }} — {{ $deal->title }} ({{ ucfirst(str_replace('_', ' ', $deal->status)) }})</option>
                    @endforeach
                </select>
                @error('deal_id')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="reason">Reason</label>
                <select class="inp" id="reason" name="reason">
                    @foreach ($reasons as $reason)
                        <option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ ucfirst(str_replace('_', ' ', $reason)) }}</option>
                    @endforeach
                </select>
                @error('reason')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="description">What went wrong?</label>
                <textarea class="inp" id="description" name="description" required>{{ old('description') }}</textarea>
                @error('description')<div class="ferr">{{ $message }}</div>@enderror
            </div>
            <button class="btn or" type="submit" style="margin-top:20px">Open dispute</button>
            <a class="btn gh" href="{{ route('brand.disputes.index') }}" style="margin-top:20px">Cancel</a>
        </form>
    </div>
</x-app-shell>
