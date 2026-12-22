<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Ops\SchedulerHealth;
use Illuminate\View\View;

/**
 * E2 (admin79 re-audit): read-only scheduler-health page.
 *
 * Lists every scheduled job (SchedulerHealth::EXPECTED_JOBS, kept in
 * lockstep with routes/console.php by SchedulerInventoryTest) with its
 * declared schedule and its success/failure heartbeats from
 * scheduled_job_heartbeats. Display only: no actions, no settings.
 */
class SchedulerHealthController extends Controller
{
    public function index(SchedulerHealth $health): View
    {
        $rows = $health->jobRows();

        return view('admin.scheduler-health.index', [
            'rows' => $rows,
            'counts' => [
                'healthy' => count(array_filter($rows, fn ($r) => $r['status'] === 'healthy')),
                'stale' => count(array_filter($rows, fn ($r) => $r['status'] === 'stale')),
                'failed' => count(array_filter($rows, fn ($r) => $r['status'] === 'failed')),
                'never' => count(array_filter($rows, fn ($r) => $r['status'] === 'never')),
            ],
        ]);
    }
}
