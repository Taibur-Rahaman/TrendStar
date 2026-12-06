<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmIssue extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    public const CATEGORIES = ['deal', 'campaign', 'payment', 'creator', 'other'];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class);
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_admin_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(CrmIssueComment::class);
    }

    public function visibleComments(): HasMany
    {
        return $this->hasMany(CrmIssueComment::class)->where('is_internal', false);
    }

    public function history(): HasMany
    {
        return $this->hasMany(CrmIssueHistory::class);
    }

    /** The creator involved in this issue, if it links a deal or a creator profile. */
    public function involvedCreatorUserId(): ?int
    {
        if ($this->creator_profile_id) {
            return CreatorProfile::where('id', $this->creator_profile_id)->value('user_id');
        }

        if ($this->deal_id) {
            return Deal::where('id', $this->deal_id)->value('creator_user_id');
        }

        return null;
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function crmIssueComments(): HasMany
    {
        return $this->hasMany(CrmIssueComment::class);
    }

    public function crmIssueHistorys(): HasMany
    {
        return $this->hasMany(CrmIssueHistory::class);
    }
}
