<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignApplication extends Model
{
    protected $fillable = ['creator_profile_id', 'quoted_rate_minor', 'proposed_amount_minor', 'currency', 'message', 'applied_at', 'decided_at'];

    protected function casts(): array
    {
        return [
            'proposed_amount_minor' => 'integer',
            'applied_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class);
    }
}
