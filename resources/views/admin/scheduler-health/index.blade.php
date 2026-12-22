<x-admin-page title="Scheduler health" label="Admin · Scheduler">
    <div class="glass panel" style="margin-top:16px">
        <p class="sm">
            <strong>{{ $counts['healthy'] }} healthy</strong> ·
            {{ $counts['stale'] }} stale ·
            {{ $counts['failed'] }} failed ·
            {{ $counts['never'] }} never recorded
            <span class="mute">of {{ count($rows) }} scheduled jobs</span>
        </p>
        <table style="margin-top:14px">
            <thead><tr><th>Job</th><th>Schedule</th><th>Expected success</th><th>Last success</th><th>Last failure</th><th>Status</th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td class="mono sm b">{{ $row['job'] }}</td>
                    <td class="sm">{{ $row['schedule'] }}</td>
                    <td class="sm">Every {{ $row['expected_hours'] }}h</td>
                    <td class="sm">{{ $row['last_success_at']?->format('d M Y H:i') ?? 'Never recorded' }}</td>
                    <td class="sm">
                        {{ $row['last_failure_at']?->format('d M Y H:i') ?? 'Never recorded' }}
                        @if ($row['last_error'])<br><span class="mute">{{ $row['last_error'] }}</span>@endif
                    </td>
                    <td class="sm"><strong>{{ $row['status_label'] }}</strong></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="sm mute" style="margin-top:10px">
            Read-only. Heartbeats are recorded by every scheduled job in
            <span class="mono">routes/console.php</span> (success and failure).
            A job is <strong>Healthy</strong> when its last success is younger than its expected
            interval (daily jobs 26h, hourly jobs 2h — the same grace the daily health check uses),
            <strong>Stale</strong> when the last success is older than that, <strong>Failed</strong>
            when the most recent heartbeat is a failure, and <strong>Never recorded</strong> when no
            heartbeat exists yet. A missing heartbeat table also shows as “Never recorded”.
        </p>
    </div>
</x-admin-page>
