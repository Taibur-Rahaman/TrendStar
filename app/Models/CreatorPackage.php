<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * CreatorPackage — TrendStar Lane B schema model (table `creator_packages`).
 */
class CreatorPackage extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'bundle_price_minor' => 'integer',
            'discount_bps' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function creatorPackageItems(): HasMany
    {
        return $this->hasMany(CreatorPackageItem::class);
    }
}
