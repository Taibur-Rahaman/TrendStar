<x-admin-page title="Clipping rate floors" label="Admin · Clipping">
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));margin-top:16px;align-items:start">
        <div class="glass panel">
            <h3>Current floors</h3>
            <p class="sm mute" style="margin-top:6px">A clipping campaign cannot offer less than this per 1,000 views.</p>
            <table style="margin-top:10px">
                <thead><tr><th>Category</th><th>Floor per 1,000 views</th><th>Source</th></tr></thead>
                <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td class="b">{{ $row['label'] }} <span class="mono xs mute">{{ $row['key'] }}</span></td>
                        <td class="mono">{{ \App\Support\Money::format((int) $row['floor_minor'], 'BDT') }}</td>
                        <td>{!! $row['override'] ? '<span class="pill or">Admin set</span>' : '<span class="pill gr">Default</span>' !!}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="glass panel">
            <h3>Set a floor</h3>
            <form method="post" action="{{ route('admin.clipping-rate-floors.store') }}">
                @csrf
                <input type="hidden" name="return" value="floors">
                <div class="fld">
                    <label for="category">Category</label>
                    <select class="inp" id="category" name="category" required>
                        @foreach ($rows as $row)<option value="{{ $row['key'] }}">{{ $row['label'] }}</option>@endforeach
                    </select>
                </div>
                <div class="fld">
                    <label for="rate_per_1000">Whole BDT per 1,000 views</label>
                    <input class="inp" id="rate_per_1000" name="rate_per_1000" type="number" min="0" max="1000000" inputmode="numeric" required>
                    <div class="xs mute" style="margin-top:5px">0 to 1,000,000. Example: 12 means BDT 12 per 1,000 views.</div>
                </div>
                <button class="btn or" type="submit" style="margin-top:16px">Save floor</button>
            </form>
        </div>
    </div>
</x-admin-page>
