<div class="glass panel" style="margin-top:16px">
    <h3>Admin history</h3>
    @forelse ($history as $row)
        <div style="padding:10px 0;border-top:1px solid var(--line)">
            <span class="mono sm b">{{ $row->action }}</span>
            <span class="sm mute"> · {{ $row->admin?->email ?? 'admin #'.$row->admin_id }} · {{ $row->created_at?->format('d M Y, H:i') }}</span>
            @if ($row->changes)<div class="mono xs mute" style="margin-top:4px;word-break:break-word">{{ json_encode($row->changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</div>@endif
        </div>
    @empty
        <p class="mute sm" style="padding:10px 0">No admin actions yet.</p>
    @endforelse
</div>
