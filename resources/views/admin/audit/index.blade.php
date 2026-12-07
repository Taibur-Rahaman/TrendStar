<x-admin-page title="Audit log" label="Admin · Audit">
    <div class="glass panel" style="margin-top:16px">
        <form method="get" action="{{ route('admin.audit.index') }}" class="row filter-bar" style="gap:10px;flex-wrap:wrap;align-items:flex-end">
            <select class="inp" name="admin_id" style="width:200px" aria-label="Admin">
                <option value="">Any admin</option>
                @foreach ($admins as $a)<option value="{{ $a->id }}" @selected((int) ($filters['admin_id'] ?? 0) === $a->id)>{{ $a->email }}</option>@endforeach
            </select>
            <select class="inp" name="action" style="width:220px" aria-label="Action">
                <option value="">Any action</option>
                @foreach ($actions as $action)<option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $action }}</option>@endforeach
            </select>
            <select class="inp" name="subject" style="width:180px" aria-label="Subject type">
                <option value="">Any subject</option>
                @foreach ($subjects as $subject)<option value="{{ $subject }}" @selected(($filters['subject'] ?? '') === $subject)>{{ $subject }}</option>@endforeach
            </select>
            <input class="inp" name="subject_id" type="number" min="1" value="{{ $filters['subject_id'] ?? '' }}" placeholder="Subject ID" style="width:120px" aria-label="Subject ID">
            <input class="inp" name="from" type="date" value="{{ $filters['from'] ?? '' }}" style="width:160px" aria-label="From date">
            <input class="inp" name="to" type="date" value="{{ $filters['to'] ?? '' }}" style="width:160px" aria-label="To date">
            <button class="btn gh" type="submit"><x-icon name="search" :size="14" />Filter</button>
        </form>
        <table style="margin-top:14px">
            <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Subject</th><th>Change</th><th>IP</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="sm mono">{{ $log->created_at?->format('d M Y H:i') }}</td>
                    <td class="sm">{{ $log->admin?->email ?? 'admin #'.$log->admin_id }}</td>
                    <td class="mono sm b">{{ $log->action }}</td>
                    <td class="sm">{{ $log->target_type ? class_basename($log->target_type).($log->target_id ? ' #'.$log->target_id : '') : '—' }}</td>
                    <td class="mono xs" style="white-space:normal;min-width:240px;max-width:520px;word-break:break-word">{{ $log->changes ? json_encode($log->changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—' }}</td>
                    <td class="mono xs mute">{{ $log->ip_address ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="mute">No entries match.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:16px">{{ $logs->links() }}</div>
    </div>
</x-admin-page>
