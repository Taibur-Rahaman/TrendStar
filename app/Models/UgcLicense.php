<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UgcLicense extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'file_delivered_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(UgcListing::class, 'ugc_listing_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brand_user_id');
    }

    public function isExclusive(): bool
    {
        return $this->license_type === 'exclusive';
    }
}
