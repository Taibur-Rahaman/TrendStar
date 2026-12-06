<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmIssueComment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean'];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(CrmIssue::class, 'crm_issue_id');
    }

    public function authorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    public function authorAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'author_admin_id');
    }

    public function authorName(): string
    {
        return $this->authorAdmin?->name ?? $this->authorUser?->name ?? 'TrendStar';
    }

    public function crmIssue(): BelongsTo
    {
        return $this->belongsTo(CrmIssue::class, 'crm_issue_id');
    }
}
