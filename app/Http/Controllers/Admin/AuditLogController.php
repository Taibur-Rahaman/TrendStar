<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Brief 8a #78: audit-log viewer with admin / action / date / subject filters. */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'admin_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'subject' => ['nullable', 'string', 'max:120'],
            'subject_id' => ['nullable', 'integer'],
        ]);

        $logs = AdminAuditLog::query()
            ->with(['admin' => fn ($q) => $q->withTrashed()])
            ->when($filters['admin_id'] ?? null, fn ($q, $v) => $q->where('admin_id', $v))
            ->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', 'like', $v.'%'))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->when($filters['subject'] ?? null, fn ($q, $v) => $q->where('target_type', 'like', '%'.$v))
            ->when($filters['subject_id'] ?? null, fn ($q, $v) => $q->where('target_id', $v))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'admins' => Admin::withTrashed()->orderBy('name')->get(['id', 'name', 'email']),
            'actions' => AdminAuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action'),
            'subjects' => AdminAuditLog::query()->whereNotNull('target_type')->select('target_type')->distinct()->pluck('target_type')
                ->map(fn ($t) => class_basename($t))->unique()->sort()->values(),
            'filters' => $filters,
        ]);
    }
}
