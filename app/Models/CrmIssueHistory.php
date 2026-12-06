<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmIssueHistory extends Model
{
    protected $table = 'crm_issue_history';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(CrmIssue::class, 'crm_issue_id');
    }

    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }

    public function changedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'changed_by_admin_id');
    }

    public function changedByName(): string
    {
        return $this->changedByAdmin?->name ?? $this->changedByUser?->name ?? 'System';
    }

    public function crmIssue(): BelongsTo
    {
        return $this->belongsTo(CrmIssue::class, 'crm_issue_id');
    }
}
