<x-admin-page title="Platform settings" label="Admin · Settings">
    <nav class="tabs" style="margin-top:16px;flex-wrap:wrap" aria-label="Settings groups">
        @foreach ($groups as $key => $label)
            <a href="{{ route('admin.settings.platform.index', ['group' => $key]) }}" style="text-decoration:none"><span class="{{ $group === $key ? 'on' : '' }}">{{ $label }}</span></a>
        @endforeach
    </nav>

    <div class="grid" style="grid-template-columns:minmax(0,2fr) minmax(260px,1fr);margin-top:16px;align-items:start" data-settings-grid>
        <form method="post" action="{{ route('admin.settings.platform.update', $group) }}" class="glass panel" novalidate>
            @csrf @method('patch')
            <h3>{{ $groups[$group] }}</h3>
            <p class="sm mute" style="margin-top:6px">Saved values override the config file defaults. Every change is written to the audit log with the old and new value.</p>
            @foreach ($defs as $key => $def)
                <div class="fld">
                    @switch($def['type'])
                        @case('bool')
                            <input type="hidden" name="{{ $key }}" value="0">
                            <label class="row check" style="gap:8px;font-size:14px"><input type="checkbox" name="{{ $key }}" value="1" @checked(old($key, $values[$key]))>{{ $def['label'] }}</label>
                            @break
                        @case('subset')
                            <label>{{ $def['label'] }}</label>
                            <div class="row" style="gap:14px;flex-wrap:wrap">
                                @foreach ($def['options'] as $optKey => $optLabel)
                                    <label class="row check sm" style="gap:6px;margin:0"><input type="checkbox" name="{{ $key }}[]" value="{{ $optKey }}" @checked(in_array($optKey, (array) old($key, $values[$key]), true))>{{ $optLabel }}</label>
                                @endforeach
                            </div>
                            @break
                        @case('string_list')
                        @case('categories')
                            <label for="{{ $key }}">{{ $def['label'] }}</label>
                            <textarea class="inp mono" id="{{ $key }}" name="{{ $key }}" rows="{{ $def['type'] === 'categories' ? 9 : 4 }}" style="height:auto;padding:10px 13px">{{ old($key, $values[$key]) }}</textarea>
                            @break
                        @case('int_list')
                            <label for="{{ $key }}">{{ $def['label'] }}</label>
                            <input class="inp" id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $values[$key]) }}" inputmode="numeric">
                            @break
                        @default
                            <label for="{{ $key }}">{{ $def['label'] }}</label>
                            <input class="inp" id="{{ $key }}" name="{{ $key }}" type="number" step="{{ $def['type'] === 'float' ? '0.1' : '1' }}" value="{{ old($key, $values[$key]) }}" inputmode="{{ $def['type'] === 'float' ? 'decimal' : 'numeric' }}">
                    @endswitch
                    <div class="xs mute" style="margin-top:5px">{{ $def['help'] }}</div>
                    @error($key)<div class="ferr">{{ $message }}</div>@enderror
                </div>
            @endforeach
            <button class="btn or" type="submit" style="margin-top:20px">Save {{ strtolower($groups[$group]) }}</button>
        </form>

        <aside class="glass panel">
            <h3>Money model</h3>
            <p class="sm mute" style="margin-top:6px">Set by the owner. Read-only here.</p>
            @foreach ($ownerSet as $label => $value)
                <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line);margin-top:6px;gap:10px"><span class="mute sm">{{ $label }}</span><span class="mono sm b" style="text-align:right">{{ $value }}</span></div>
            @endforeach
        </aside>
    </div>
</x-admin-page>
