<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * CreatorPackageItem — TrendStar Lane B schema model (table `creator_package_items`).
 */
class CreatorPackageItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public function creatorPackage(): BelongsTo
    {
        return $this->belongsTo(CreatorPackage::class, 'creator_package_id');
    }
}
