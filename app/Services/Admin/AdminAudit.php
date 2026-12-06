<?php

namespace App\Services\Admin;

use App\Models\Admin;
use App\Models\AdminAuditLog;

class AdminAudit
{
    public static function log(Admin $admin, string $action, ?string $targetType = null, ?int $targetId = null, ?array $changes = null, ?string $ip = null): AdminAuditLog
    {
        return AdminAuditLog::create([
            'admin_id' => $admin->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'changes' => $changes,
            'ip_address' => $ip,
        ]);
    }
}
