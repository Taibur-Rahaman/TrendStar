<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConnectedSocialAccount extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_business_or_creator' => 'boolean',
            'token_expires_at' => 'datetime',
            'connected_at' => 'datetime',
            'disconnected_at' => 'datetime',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class);
    }

    public function bioVerifications(): HasMany
    {
        return $this->hasMany(BioVerification::class);
    }

    public function badgeLabel(): string
    {
        return $this->status === 'connected' ? 'Connected' : 'Claimed';
    }

    public function socialStatSnapshots(): HasMany
    {
        return $this->hasMany(SocialStatSnapshot::class);
    }
}
